<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use RefactorCircus\Heckler\Domains\Attachment\Actions\StoreAttachmentsAction;
use RefactorCircus\Heckler\Domains\Attachment\Enums\ScanStatus;
use RefactorCircus\Heckler\Domains\Attachment\Events\AttachmentsStoredActionEvent;
use RefactorCircus\Heckler\Domains\Attachment\Events\AttachmentsStoringActionEvent;
use RefactorCircus\Heckler\Domains\Attachment\Exceptions\ImageSupportMissingException;
use RefactorCircus\Heckler\Domains\Attachment\Jobs\ScanAttachmentJob;
use RefactorCircus\Heckler\Domains\Attachment\Models\AttachmentModel;
use RefactorCircus\Heckler\Domains\Attachment\Support\AttachmentName;
use RefactorCircus\Heckler\Domains\Attachment\Support\AttachmentRules;
use RefactorCircus\Heckler\Domains\Attachment\Support\ImageSanitiser;

/*
 * Storing a report's files (criteria 8 and 74): sniffed types, limits,
 * random private paths, metadata stripping and the queued scan.
 */

const ATTACHMENT_REPORT_ID = '01jfz0000000000000000000aa';

beforeEach(function (): void {
    Storage::fake('local');
    Queue::fake();

    config([
        'heckler.attachments.enabled' => true,
        'heckler.attachments.disk' => 'local',
        'heckler.attachments.strip_metadata' => true,
    ]);
});

/**
 * A JPEG carrying an EXIF segment with a GPS-like secret in it.
 */
function jpegWithExif(string $secret): string
{
    $jpeg = testImage('jpeg');
    $payload = "Exif\0\0II*\0\x08\0\0\0\0\0".$secret;
    $segment = "\xFF\xE1".pack('n', strlen($payload) + 2).$payload;

    return substr($jpeg, 0, 2).$segment.substr($jpeg, 2);
}

/**
 * A PNG carrying a tEXt chunk with a secret in it.
 */
function pngWithText(string $secret): string
{
    $png = testImage('png');
    $data = "Comment\0".$secret;
    $chunk = pack('N', strlen($data)).'tEXt'.$data.pack('N', crc32('tEXt'.$data));

    // After the 8-byte signature and the 25-byte IHDR chunk.
    return substr($png, 0, 33).$chunk.substr($png, 33);
}

/**
 * @param  list<UploadedFile>  $files
 * @return Collection<int, AttachmentModel>
 */
function storeAttachments(array $files, string $reportId = ATTACHMENT_REPORT_ID): Collection
{
    return app(StoreAttachmentsAction::class)->execute($reportId, $files);
}

function attachmentError(Closure $store): string
{
    try {
        $store();
    } catch (ValidationException $exception) {
        return (string) array_key_first($exception->errors()).': '.collect($exception->errors())->flatten()->first();
    }

    throw new RuntimeException('No validation error was raised.');
}

it('stores a screenshot under a random private path with what was sniffed', function (): void {
    $bytes = testImage('png', 40, 30);

    $attachment = storeAttachments([UploadedFile::fake()->createWithContent('My Screenshot.png', $bytes)])->sole();

    expect($attachment->report_id)->toBe(ATTACHMENT_REPORT_ID)
        ->and($attachment->disk)->toBe('local')
        ->and($attachment->path)->toMatch('#^heckler/attachments/[A-Za-z0-9]{40}\.png$#')
        ->and($attachment->path)->not->toContain('Screenshot')
        ->and($attachment->name)->toBe('My Screenshot.png')
        ->and($attachment->mime)->toBe('image/png')
        ->and($attachment->width)->toBe(40)
        ->and($attachment->height)->toBe(30)
        ->and($attachment->scan_status)->toBe(ScanStatus::Pending)
        ->and($attachment->scanned_at)->toBeNull();

    $stored = (string) Storage::disk('local')->get($attachment->path);

    expect($attachment->size)->toBe(strlen($stored))
        ->and($attachment->sha256)->toBe(hash('sha256', $stored))
        ->and(Storage::disk('local')->getVisibility($attachment->path))->toBe('private');
});

it('stores two uploads of one name under different paths', function (): void {
    $attachments = storeAttachments([
        UploadedFile::fake()->createWithContent('shot.png', testImage()),
        UploadedFile::fake()->createWithContent('shot.png', testImage()),
    ]);

    expect($attachments)->toHaveCount(2)
        ->and($attachments[0]->path)->not->toBe($attachments[1]->path);
});

it('queues one scan per file carrying the attachment id only', function (): void {
    $attachments = storeAttachments([
        UploadedFile::fake()->createWithContent('secret-plans.png', testImage()),
        UploadedFile::fake()->createWithContent('b.jpg', testImage('jpeg')),
    ]);

    Queue::assertPushed(ScanAttachmentJob::class, 2);

    foreach ($attachments as $attachment) {
        Queue::assertPushed(ScanAttachmentJob::class, fn (ScanAttachmentJob $job): bool => $job->attachmentId === $attachment->id
            && ! str_contains(serialize($job), 'secret-plans'));
    }
});

it('stores nothing and queues nothing for no files', function (): void {
    expect(storeAttachments([]))->toBeEmpty();

    Queue::assertNothingPushed();
});

it('dispatches its event pair with ids and a count, never names', function (): void {
    Event::fake([AttachmentsStoringActionEvent::class, AttachmentsStoredActionEvent::class]);

    $attachment = storeAttachments([UploadedFile::fake()->createWithContent('secret-plans.png', testImage())])->sole();

    Event::assertDispatched(AttachmentsStoringActionEvent::class, fn (AttachmentsStoringActionEvent $event): bool => $event->reportId === ATTACHMENT_REPORT_ID && $event->count === 1);
    Event::assertDispatched(AttachmentsStoredActionEvent::class, fn (AttachmentsStoredActionEvent $event): bool => $event->attachmentIds === [$attachment->id]
        && ! str_contains(serialize($event), 'secret-plans'));
});

it('sanitises the name to its base, without control or path characters', function (string $sent, string $extension, string $kept): void {
    expect(AttachmentName::sanitise($sent, $extension))->toBe($kept);
})->with([
    'a unix path' => ['../../etc/passwd.png', 'png', 'passwd.png'],
    'a windows path' => ['C:\\Users\\ada\\shot.png', 'png', 'shot.png'],
    'control characters' => ["sh\x00o\x1Ft\x7F.png", 'png', 'shot.png'],
    'reserved characters' => ['a<b>c:d"e|f?g*.png', 'png', 'abcdefg.png'],
    'a right-to-left override' => ["shot\u{202E}gnp.exe.png", 'png', 'shotgnp.exe.png'],
    'nothing left' => ['../', 'png', 'attachment.png'],
    'leading dots' => ['..hidden.png', 'png', 'hidden.png'],
    'unicode kept' => ['écran ☕.png', 'png', 'écran ☕.png'],
]);

it('shortens a long name to 120 characters and keeps its extension', function (): void {
    $name = AttachmentName::sanitise(str_repeat('a', 300).'.png', 'png');

    expect(mb_strlen($name))->toBe(120)
        ->and($name)->toEndWith('aaa.png');
});

it('stores the sanitised name', function (): void {
    $attachment = storeAttachments([UploadedFile::fake()->createWithContent("../..\\evil\x00name.png", testImage())])->sole();

    expect($attachment->name)->toBe('evilname.png');
});

it('refuses content whose sniffed type is not allowed or does not match the extension', function (string $name, Closure $content, string $message): void {
    $error = attachmentError(fn () => storeAttachments([UploadedFile::fake()->createWithContent($name, $content())]));

    expect($error)->toBe('attachments.0: '.$message);

    expect(Storage::disk('local')->allFiles())->toBeEmpty()
        ->and(AttachmentModel::query()->count())->toBe(0);
    Queue::assertNothingPushed();
})->with([
    'HTML renamed to png' => ['shot.png', fn (): string => '<!DOCTYPE html><html><body><script>alert(1)</script></body></html>', 'The file is not an accepted type, or its content does not match its extension.'],
    'SVG named svg' => ['shot.svg', fn (): string => '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg" width="1" height="1"></svg>', 'The file is not an accepted type, or its content does not match its extension.'],
    'SVG renamed to png' => ['shot.png', fn (): string => '<svg xmlns="http://www.w3.org/2000/svg" width="1" height="1"></svg>', 'The file is not an accepted type, or its content does not match its extension.'],
    'a png named jpg' => ['shot.jpg', fn (): string => testImage('png'), 'The file is not an accepted type, or its content does not match its extension.'],
    'a pdf while pdf is off' => ['doc.pdf', fn (): string => "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF", 'The file is not an accepted type, or its content does not match its extension.'],
    'plain text while txt is off' => ['notes.txt', fn (): string => 'just some notes', 'The file is not an accepted type, or its content does not match its extension.'],
    'an empty file' => ['shot.png', fn (): string => '', 'The file could not be read.'],
    'a truncated image' => ['shot.png', fn (): string => substr(testImage('png'), 0, 30), 'The image could not be read.'],
]);

it('refuses SVG and HTML even when a host lists them', function (): void {
    config(['heckler.attachments.mimes' => ['png', 'svg', 'html', 'txt']]);

    expect(attachmentError(fn () => storeAttachments([UploadedFile::fake()->createWithContent('a.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>')])))
        ->toStartWith('attachments.0:')
        ->and(attachmentError(fn () => storeAttachments([UploadedFile::fake()->createWithContent('a.txt', '<html><body>hi</body></html>')])))
        ->toStartWith('attachments.0:');
});

it('accepts pdf and txt once a host opts in', function (): void {
    config(['heckler.attachments.mimes' => ['png', 'pdf', 'txt']]);

    $attachments = storeAttachments([
        UploadedFile::fake()->createWithContent('doc.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF"),
        UploadedFile::fake()->createWithContent('notes.txt', 'just some notes'),
    ]);

    expect($attachments->pluck('mime')->all())->toBe(['application/pdf', 'text/plain'])
        ->and($attachments->pluck('width')->all())->toBe([null, null])
        ->and($attachments[1]->path)->toEndWith('.txt');
});

it('accepts jpeg and webp images', function (): void {
    $attachments = storeAttachments([
        UploadedFile::fake()->createWithContent('a.jpeg', testImage('jpeg')),
        UploadedFile::fake()->createWithContent('b.webp', testImage('webp')),
    ]);

    expect($attachments->pluck('mime')->all())->toBe(['image/jpeg', 'image/webp']);
});

it('refuses a file over the size limit', function (): void {
    config(['heckler.attachments.max_kilobytes' => 1]);

    expect(attachmentError(fn () => storeAttachments([UploadedFile::fake()->createWithContent('a.txt', str_repeat('x', 1025))])))
        ->toBe('attachments.0: The file is larger than 1 kilobytes.');
});

it('refuses more files than allowed', function (): void {
    $files = array_map(fn (int $i): UploadedFile => UploadedFile::fake()->createWithContent("{$i}.png", testImage()), range(1, 4));

    expect(attachmentError(fn () => storeAttachments($files)))->toBe('attachments: At most 3 files may be attached.');
});

it('refuses an image beyond the largest dimension', function (): void {
    config(['heckler.attachments.max_dimension' => 10]);

    expect(attachmentError(fn () => storeAttachments([UploadedFile::fake()->createWithContent('a.png', testImage('png', 11, 5))])))
        ->toBe('attachments.0: The image is larger than 10 by 10 pixels.');
});

it('refuses files while attachments are off', function (): void {
    config(['heckler.attachments.enabled' => false]);

    expect(attachmentError(fn () => storeAttachments([UploadedFile::fake()->createWithContent('a.png', testImage())])))
        ->toBe('attachments: Attachments are not accepted.');
});

it('writes nothing when a later file is refused', function (): void {
    attachmentError(fn () => storeAttachments([
        UploadedFile::fake()->createWithContent('good.png', testImage()),
        UploadedFile::fake()->createWithContent('bad.png', '<html></html>'),
    ]));

    expect(Storage::disk('local')->allFiles())->toBeEmpty()
        ->and(AttachmentModel::query()->count())->toBe(0);
});

it('strips EXIF and GPS data by re-encoding', function (): void {
    $original = jpegWithExif('GPS-51.5072N-0.1276W');

    expect($original)->toContain('Exif')->toContain('GPS-51.5072N');

    $attachment = storeAttachments([UploadedFile::fake()->createWithContent('a.jpg', $original)])->sole();
    $stored = (string) Storage::disk('local')->get($attachment->path);

    expect($stored)->not->toContain('Exif')
        ->and($stored)->not->toContain('GPS-51.5072N')
        ->and(getimagesizefromstring($stored))->not->toBeFalse()
        ->and($attachment->sha256)->toBe(hash('sha256', $stored));
});

it('strips text chunks from a png', function (): void {
    $attachment = storeAttachments([UploadedFile::fake()->createWithContent('a.png', pngWithText('home-address'))])->sole();

    expect((string) Storage::disk('local')->get($attachment->path))->not->toContain('home-address');
});

it('keeps the file as sent while stripping is off', function (): void {
    config(['heckler.attachments.strip_metadata' => false]);
    $original = jpegWithExif('GPS-51.5072N-0.1276W');

    $attachment = storeAttachments([UploadedFile::fake()->createWithContent('a.jpg', $original)])->sole();

    expect(Storage::disk('local')->get($attachment->path))->toBe($original);
});

it('refuses to store an image unstripped when GD is gone at run time', function (): void {
    app()->instance(ImageSanitiser::class, new ImageSanitiser(gdAvailable: false));

    storeAttachments([UploadedFile::fake()->createWithContent('a.png', testImage())]);
})->throws(ImageSupportMissingException::class);

it('offers the upload rules for the submit input', function (): void {
    $png = UploadedFile::fake()->createWithContent('a.png', testImage());

    expect(Validator::make(['attachments' => [$png]], AttachmentRules::forUpload())->passes())->toBeTrue()
        ->and(Validator::make(['attachments' => [UploadedFile::fake()->createWithContent('a.svg', '<svg/>')]], AttachmentRules::forUpload())->passes())->toBeFalse()
        ->and(Validator::make(['attachments' => array_fill(0, 4, $png)], AttachmentRules::forUpload())->passes())->toBeFalse()
        ->and(Validator::make([], AttachmentRules::forUpload())->passes())->toBeTrue();

    config(['heckler.attachments.enabled' => false]);

    expect(AttachmentRules::forUpload())->toBe(['attachments' => ['prohibited']])
        ->and(Validator::make(['attachments' => [$png]], AttachmentRules::forUpload())->passes())->toBeFalse();
});
