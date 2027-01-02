<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Attachment\Actions;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RefactorCircus\Heckler\Domains\Attachment\Enums\ScanStatus;
use RefactorCircus\Heckler\Domains\Attachment\Events\AttachmentsStoredActionEvent;
use RefactorCircus\Heckler\Domains\Attachment\Events\AttachmentsStoringActionEvent;
use RefactorCircus\Heckler\Domains\Attachment\Events\AttachmentsStoringFailedActionEvent;
use RefactorCircus\Heckler\Domains\Attachment\Jobs\ScanAttachmentJob;
use RefactorCircus\Heckler\Domains\Attachment\Models\AttachmentModel;
use RefactorCircus\Heckler\Domains\Attachment\Support\AttachmentName;
use RefactorCircus\Heckler\Domains\Attachment\Support\AttachmentRules;
use RefactorCircus\Heckler\Domains\Attachment\Support\ImageSanitiser;
use RefactorCircus\Heckler\Domains\Attachment\Support\MimeSniffer;
use RefactorCircus\Heckler\Support\Tables;
use RefactorCircus\Keystone\Actions\Action;
use RefactorCircus\Keystone\Packages\PackageRegistry;
use Throwable;

/**
 * Store the files sent with a report. Each file's type is sniffed from its
 * content and must match its extension; SVG and HTML never pass. Sizes and
 * image dimensions are checked, images are re-encoded to drop their
 * metadata when `strip_metadata` is on, and every file goes to the private
 * `attachments.disk` under a random path. A scan is queued for each file
 * once the rows commit.
 *
 * The report's submit calls it inside its own transaction; every file is
 * checked before any is written, and a failure removes what was written.
 */
final class StoreAttachmentsAction extends Action
{
    public const string FIELD = 'attachments';

    public function __construct(
        private readonly Repository $config,
        private readonly MimeSniffer $sniffer,
        private readonly ImageSanitiser $sanitiser,
    ) {}

    /**
     * @param  list<UploadedFile>  $files
     * @return Collection<int, AttachmentModel>
     *
     * @throws ValidationException
     */
    protected function handle(string $reportId, array $files): Collection
    {
        $announced = [$reportId, count($files)];

        AttachmentsStoringActionEvent::dispatch(...$announced);

        try {
            $attachments = $this->perform($reportId, $files);
        } catch (Throwable $exception) {
            AttachmentsStoringFailedActionEvent::dispatch($exception, ...$announced);

            throw $exception;
        }

        AttachmentsStoredActionEvent::dispatch($reportId, array_values(array_map(
            fn (AttachmentModel $attachment): string => $attachment->id,
            $attachments->all(),
        )));

        return $attachments;
    }

    /**
     * @param  list<UploadedFile>  $files
     * @return Collection<int, AttachmentModel>
     */
    private function perform(string $reportId, array $files): Collection
    {
        if ($files === []) {
            return new Collection;
        }

        if (! app(PackageRegistry::class)->get('heckler')->active('attachments')) {
            throw ValidationException::withMessages([self::FIELD => 'Attachments are not accepted.']);
        }

        $maxFiles = AttachmentRules::integer($this->config, 'max_files', 3);

        if (count($files) > $maxFiles) {
            throw ValidationException::withMessages([self::FIELD => "At most {$maxFiles} files may be attached."]);
        }

        $prepared = [];

        foreach ($files as $index => $file) {
            $prepared[] = $this->prepare($file, self::FIELD.'.'.$index);
        }

        $disk = (string) $this->config->get('heckler.attachments.disk', 'local');
        $written = [];

        try {
            foreach ($prepared as $index => $file) {
                $path = 'heckler/attachments/'.Str::random(40).'.'.$file['extension'];
                Storage::disk($disk)->put($path, $file['bytes'], ['visibility' => 'private']);
                $written[] = $path;
                $prepared[$index]['path'] = $path;
            }

            $attachments = Tables::db()->transaction(fn (): Collection => new Collection(array_map(
                fn (array $file): AttachmentModel => AttachmentModel::query()->create([
                    'report_id' => $reportId,
                    'disk' => $disk,
                    'path' => $file['path'],
                    'name' => $file['name'],
                    'mime' => $file['mime'],
                    'size' => strlen($file['bytes']),
                    'sha256' => hash('sha256', $file['bytes']),
                    'width' => $file['width'],
                    'height' => $file['height'],
                    'scan_status' => ScanStatus::Pending,
                ]),
                $prepared,
            )));
        } catch (Throwable $exception) {
            // No row names these files, so nothing would ever delete them.
            Storage::disk($disk)->delete($written);

            throw $exception;
        }

        foreach ($attachments as $attachment) {
            ScanAttachmentJob::dispatch($attachment->id)->afterCommit();
        }

        return $attachments;
    }

    /**
     * Check one file and read what is stored of it.
     *
     * @return array{bytes: string, mime: string, extension: string, name: string, width: int|null, height: int|null, path: string}
     *
     * @throws ValidationException
     */
    private function prepare(UploadedFile $file, string $field): array
    {
        $maxKilobytes = AttachmentRules::integer($this->config, 'max_kilobytes', 5120);
        $path = $file->getRealPath();
        $bytes = $file->isValid() && $path !== false ? (string) file_get_contents($path) : '';

        if ($bytes === '') {
            throw ValidationException::withMessages([$field => 'The file could not be read.']);
        }

        if (strlen($bytes) > $maxKilobytes * 1024) {
            throw ValidationException::withMessages([$field => "The file is larger than {$maxKilobytes} kilobytes."]);
        }

        $extension = strtolower($file->getClientOriginalExtension());
        $mime = $this->sniffer->accept($bytes, $extension, (array) $this->config->get('heckler.attachments.mimes', []));

        if ($mime === null) {
            throw ValidationException::withMessages([$field => 'The file is not an accepted type, or its content does not match its extension.']);
        }

        [$width, $height] = [null, null];

        if (str_starts_with($mime, 'image/')) {
            [$bytes, $width, $height] = $this->prepareImage($bytes, $mime, $field);
        }

        return [
            'bytes' => $bytes,
            'mime' => $mime,
            'extension' => self::extensionFor($mime),
            'name' => AttachmentName::sanitise($file->getClientOriginalName(), $extension),
            'width' => $width,
            'height' => $height,
            'path' => '',
        ];
    }

    /**
     * Check an image's dimensions and drop its metadata.
     *
     * @return array{0: string, 1: int, 2: int}
     *
     * @throws ValidationException
     */
    private function prepareImage(string $bytes, string $mime, string $field): array
    {
        $size = @getimagesizefromstring($bytes);

        if ($size === false || $size[0] < 1 || $size[1] < 1) {
            throw ValidationException::withMessages([$field => 'The image could not be read.']);
        }

        $maxDimension = AttachmentRules::integer($this->config, 'max_dimension', 8000);

        if ($size[0] > $maxDimension || $size[1] > $maxDimension) {
            throw ValidationException::withMessages([$field => "The image is larger than {$maxDimension} by {$maxDimension} pixels."]);
        }

        if ((bool) $this->config->get('heckler.attachments.strip_metadata', true)) {
            $bytes = $this->sanitiser->sanitise($bytes, $mime)
                ?? throw ValidationException::withMessages([$field => 'The image could not be read.']);
        }

        return [$bytes, $size[0], $size[1]];
    }

    /**
     * The extension a file of the sniffed type is stored with.
     */
    private static function extensionFor(string $mime): string
    {
        foreach (MimeSniffer::TYPES as $type) {
            if ($type['mime'] === $mime) {
                return $type['extensions'][0];
            }
        }

        return 'bin';
    }
}
