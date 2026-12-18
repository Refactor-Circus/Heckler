<?php

declare(strict_types=1);

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Auth\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RefactorCircus\Heckler\Domains\Attachment\Models\AttachmentModel;
use RefactorCircus\Heckler\Domains\Report\Actions\SubmitReportAction;
use RefactorCircus\Heckler\Domains\Report\Data\SubmitReportData;
use RefactorCircus\Heckler\Domains\Report\Enums\PublicStatus;
use RefactorCircus\Heckler\Domains\Report\Enums\ReportStatus;
use RefactorCircus\Heckler\Domains\Report\Events\ReportSubmittedActionEvent;
use RefactorCircus\Heckler\Domains\Report\Events\ReportSubmittingActionEvent;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;
use RefactorCircus\Heckler\Domains\Report\Support\Pipeline;
use RefactorCircus\Heckler\Domains\Report\Support\ReportContext;
use RefactorCircus\Heckler\Facades\Heckler;
use RefactorCircus\Keystone\Support\Surface;

/*
 * Submitting a report (criteria 13, 14 and 71): the row, its context, its
 * attachments, the input rules and the abuse guards every surface shares.
 */

const SUBMITTED_MESSAGE = 'The export button does nothing on the orders page.';

// The pipeline a submit starts is PipelineTest's; here it only records.
beforeEach(fn (): Pipeline => fakePipeline());

/**
 * Submit as a surface does: validate the input with the Data's rules, then
 * run the action.
 *
 * @param  array<string, mixed>  $input
 */
function submitReport(array $input = [], ?Authenticatable $user = null): ReportModel
{
    return app(SubmitReportAction::class)->execute(
        SubmitReportData::from(['message' => SUBMITTED_MESSAGE, ...$input]),
        $user ?? User::query()->where('email', 'ada-lovelace@example.com')->first() ?? user(),
    );
}

/**
 * The validation messages of a call, keyed by field.
 *
 * @return array<string, array<int, string>>
 */
function validationErrors(Closure $call): array
{
    try {
        $call();
    } catch (ValidationException $exception) {
        return $exception->errors();
    }

    throw new RuntimeException('No validation error was thrown.');
}

it('stores a received report with a reference and an idempotency key', function (): void {
    $user = user();

    $report = submitReport(['message' => "  First line.\n\nSecond line of the report.  \n", 'contact_consent' => true], $user)->fresh();

    expect($report)
        ->reference->toMatch('/^FR-[0-9A-Z]{26}$/')
        ->idempotency_key->toMatch('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/')
        ->message->toBe("First line.\n\nSecond line of the report.")
        ->type->toBe('other')
        ->status->toBe(ReportStatus::Received)
        ->public_status->toBe(PublicStatus::Received)
        ->contact_consent->toBeTrue()
        ->contact_consent_at->not->toBeNull()
        ->submitted_at->not->toBeNull()
        ->user_type->toBe($user->getMorphClass())
        ->user_id->toBe((string) $user->getKey())
        ->attempts->toBe(0);
});

it('uses the reporter\'s type, the configured prefix and default type', function (): void {
    config(['heckler.reference_prefix' => 'FB-', 'heckler.submissions.default_type' => 'idea']);

    expect(submitReport(['type' => 'bug']))->type->toBe('bug')->reference->toStartWith('FB-')
        ->and(submitReport(['message' => 'A different thing entirely.']))->type->toBe('idea')
        ->contact_consent->toBeFalse()
        ->contact_consent_at->toBeNull();
});

it('announces the report with its id and reference only', function (): void {
    Event::fake([ReportSubmittingActionEvent::class, ReportSubmittedActionEvent::class]);

    $report = submitReport(['type' => 'bug', 'metadata' => ['plan' => 'pro']]);

    Event::assertDispatched(ReportSubmittingActionEvent::class, fn (ReportSubmittingActionEvent $event): bool => $event->type === 'bug' && $event->attachmentCount === 0);
    Event::assertDispatched(ReportSubmittedActionEvent::class, fn (ReportSubmittedActionEvent $event): bool => $event->reportId === $report->id && $event->reference === $report->reference);

    foreach ([new ReportSubmittingActionEvent('bug', false, 0), new ReportSubmittedActionEvent($report->id, $report->reference)] as $event) {
        expect(json_encode(get_object_vars($event)))->not->toContain('export button')->not->toContain('pro');
    }
});

describe('context', function (): void {
    it('records the surface, the server, the page path, the user agent and the organization', function (): void {
        request()->headers->set('User-Agent', 'FeedbackClient/1.0');
        request()->server->set('REMOTE_ADDR', '203.0.113.9');
        Heckler::organizationUsing(fn (): array => ['type' => 'team', 'id' => 42, 'name' => 'Acme']);

        $report = app(Surface::class)->using('mcp', fn (): ReportModel => app(SubmitReportAction::class)->execute(
            SubmitReportData::fromValidated(['message' => SUBMITTED_MESSAGE, 'page' => 'https://app.test/orders?token=abc#row-3', 'server' => 'Acme Assistant']),
            user(),
        ));

        expect($report->fresh())
            ->surface->toBe('mcp')
            ->server->toBe('Acme Assistant')
            ->page->toBe('https://app.test/orders')
            ->user_agent->toBe('FeedbackClient/1.0')
            ->organization_type->toBe('team')
            ->organization_id->toBe('42')
            ->and(json_encode($report->fresh()?->getAttributes()))->not->toContain('203.0.113.9');
    });

    it('keeps the query string when stripping is off and drops the user agent when capturing is off', function (): void {
        config(['heckler.context.page.strip_query' => false, 'heckler.context.capture_user_agent' => false]);
        request()->headers->set('User-Agent', 'FeedbackClient/1.0');

        expect(submitReport(['page' => '/orders?tab=open']))
            ->page->toBe('/orders?tab=open')
            ->user_agent->toBeNull()
            ->surface->toBe('cli')
            ->server->toBeNull()
            ->organization_type->toBeNull();
    });

    it('never lets client input name the server', function (): void {
        expect(SubmitReportData::from(['message' => SUBMITTED_MESSAGE, 'server' => 'Spoofed'])->server)->toBeNull();
    });

    it('strips the query string and fragment of a page', function (string $page, string $stored): void {
        expect(ReportContext::page($page))->toBe($stored);
    })->with([
        ['/orders?token=abc', '/orders'],
        ['/orders#token=abc', '/orders'],
        ['https://app.test/a/b?x=1#y', 'https://app.test/a/b'],
        ['/plain', '/plain'],
    ]);
});

describe('redaction', function (): void {
    it('keeps the reporter\'s own text at rest by default, counting what would be redacted', function (): void {
        $report = submitReport(['message' => 'My card 4111 1111 1111 1111 was charged twice.', 'metadata' => ['contact' => 'ada@example.com']]);

        expect($report->fresh())
            ->message->toBe('My card 4111 1111 1111 1111 was charged twice.')
            ->metadata->toBe(['contact' => 'ada@example.com'])
            ->redactions->toBe(2);
    });

    it('redacts the message, metadata and page at rest when redaction.at_rest is on', function (): void {
        config(['heckler.redaction.at_rest' => true]);

        $report = submitReport([
            'message' => 'My card 4111 1111 1111 1111 was charged twice.',
            'metadata' => ['contact' => 'ada@example.com'],
            'page' => '/users/ada@example.com/billing',
        ])->fresh();

        expect($report->message)->toBe('My card [redacted:card] was charged twice.')
            ->and($report->metadata)->toBe(['contact' => '[redacted:email]'])
            ->and($report->page)->toBe('/users/[redacted:email]/billing')
            ->and($report->redactions)->toBe(3);
    });
});

describe('input rules', function (): void {
    it('refuses what criterion 13 refuses', function (array $input, string $field): void {
        expect(validationErrors(fn (): SubmitReportData => SubmitReportData::from($input)))->toHaveKey($field);
    })->with([
        'no message' => [[], 'message'],
        'too short once trimmed' => [['message' => '   short    '], 'message'],
        'too long' => [['message' => str_repeat('a', 5001)], 'message'],
        'unknown type' => [['message' => SUBMITTED_MESSAGE, 'type' => 'rant'], 'type'],
        'consent not a boolean' => [['message' => SUBMITTED_MESSAGE, 'contact_consent' => 'maybe'], 'contact_consent'],
        'page too long' => [['message' => SUBMITTED_MESSAGE, 'page' => '/'.str_repeat('a', 2048)], 'page'],
        'metadata not a map' => [['message' => SUBMITTED_MESSAGE, 'metadata' => 'plan=pro'], 'metadata'],
        'metadata key with capitals' => [['message' => SUBMITTED_MESSAGE, 'metadata' => ['Plan' => 'pro']], 'metadata'],
        'metadata key too long' => [['message' => SUBMITTED_MESSAGE, 'metadata' => [str_repeat('k', 41) => 'pro']], 'metadata'],
        'metadata list' => [['message' => SUBMITTED_MESSAGE, 'metadata' => ['pro']], 'metadata'],
        'too many metadata keys' => [['message' => SUBMITTED_MESSAGE, 'metadata' => array_combine(range('a', 'k'), array_fill(0, 11, 'v'))], 'metadata'],
        'metadata value too long' => [['message' => SUBMITTED_MESSAGE, 'metadata' => ['plan' => str_repeat('v', 201)]], 'metadata.plan'],
        'metadata value not a string' => [['message' => SUBMITTED_MESSAGE, 'metadata' => ['plan' => ['nested']]], 'metadata.plan'],
    ]);

    it('follows the configured message lengths and types', function (): void {
        config(['heckler.submissions.message_min_length' => 3, 'heckler.submissions.message_max_length' => 20, 'heckler.types.rant' => ['label' => 'Rant', 'file' => false, 'tracker_type' => null]]);

        expect(SubmitReportData::from(['message' => 'abc', 'type' => 'rant']))->type->toBe('rant')
            ->and(validationErrors(fn (): SubmitReportData => SubmitReportData::from(['message' => str_repeat('a', 21)])))->toHaveKey('message');
    });

    it('rejects attachments while they are off, not ignores them', function (): void {
        $errors = validationErrors(fn (): SubmitReportData => SubmitReportData::from([
            'message' => SUBMITTED_MESSAGE,
            'attachments' => [UploadedFile::fake()->createWithContent('a.png', testImage())],
        ]));

        expect($errors)->toHaveKey('attachments');
    });
});

describe('attachments', function (): void {
    beforeEach(function (): void {
        Storage::fake('local');
        Queue::fake();
        config(['heckler.attachments.enabled' => true, 'heckler.attachments.disk' => 'local']);
    });

    it('stores them with the report through StoreAttachmentsAction', function (): void {
        $report = submitReport(['attachments' => [UploadedFile::fake()->createWithContent('shot.png', testImage())]]);

        expect($report->attachments)->toHaveCount(1)
            ->and($report->attachments->first()?->name)->toBe('shot.png');
        Storage::disk('local')->assertExists((string) $report->attachments->first()?->path);
    });

    it('stores no report when an attachment is refused', function (): void {
        $errors = validationErrors(fn (): ReportModel => submitReport(['attachments' => [
            UploadedFile::fake()->createWithContent('shot.png', testImage()),
            UploadedFile::fake()->createWithContent('page.png', '<html><script>alert(1)</script></html>'),
        ]]));

        expect($errors)->toHaveKey('attachments.1')
            ->and(ReportModel::query()->count())->toBe(0)
            ->and(AttachmentModel::query()->count())->toBe(0)
            ->and(Storage::disk('local')->allFiles())->toBe([]);
    });

    it('refuses more files than attachments.max_files', function (): void {
        $files = array_map(fn (int $i): UploadedFile => UploadedFile::fake()->createWithContent("s{$i}.png", testImage()), range(1, 4));

        expect(validationErrors(fn (): SubmitReportData => SubmitReportData::from(['message' => SUBMITTED_MESSAGE, 'attachments' => $files])))
            ->toHaveKey('attachments');
    });
});

describe('abuse guards', function (): void {
    it('refuses a user over rate_limit.per_user', function (): void {
        config(['heckler.rate_limit.per_user' => ['max' => 2, 'decay_seconds' => 3600]]);
        $user = user();

        submitReport(['message' => 'The first distinct report here.'], $user);
        submitReport(['message' => 'The second distinct report here.'], $user);
        $errors = validationErrors(fn (): ReportModel => submitReport(['message' => 'The third distinct report here.'], $user));

        expect($errors['message'][0])->toContain('a lot of feedback recently')
            ->and(submitReport(['message' => 'Someone else may still send.'], user('Grace Hopper')))->toBeInstanceOf(ReportModel::class);
    });

    it('frees the user again once the decay passes', function (): void {
        config(['heckler.rate_limit.per_user' => ['max' => 1, 'decay_seconds' => 60]]);
        $user = user();

        submitReport(['message' => 'The first distinct report here.'], $user);
        Carbon::setTestNow(Carbon::now()->addSeconds(61));

        expect(submitReport(['message' => 'The second distinct report here.'], $user))->toBeInstanceOf(ReportModel::class);
    });

    it('refuses an organization over rate_limit.per_organization', function (): void {
        config(['heckler.rate_limit.per_organization' => ['max' => 2, 'decay_seconds' => 3600]]);
        Heckler::organizationUsing(fn (): array => ['type' => 'team', 'id' => 7]);

        submitReport(['message' => 'The first distinct report here.'], user('One'));
        submitReport(['message' => 'The second distinct report here.'], user('Two'));
        $errors = validationErrors(fn (): ReportModel => submitReport(['message' => 'The third distinct report here.'], user('Three')));

        expect($errors['message'][0])->toContain('Your organization');
    });

    it('does not count a refused report against the rate', function (): void {
        config(['heckler.rate_limit.per_user' => ['max' => 1, 'decay_seconds' => 3600]]);
        $user = user();

        validationErrors(fn (): ReportModel => submitReport(['message' => 'https://a.test https://b.test https://c.test https://d.test https://e.test https://f.test'], $user));

        expect(submitReport([], $user))->toBeInstanceOf(ReportModel::class);
    });

    it('refuses the same message from the same user within the repeat window', function (): void {
        $user = user();
        submitReport(['message' => 'The Export button   does nothing.'], $user);

        $errors = validationErrors(fn (): ReportModel => submitReport(['message' => "the export BUTTON does\nnothing."], $user));

        expect($errors)->toBe(['message' => ['We already have this report.']])
            ->and(submitReport(['message' => 'The Export button does nothing.'], user('Grace Hopper')))->toBeInstanceOf(ReportModel::class);
    });

    it('accepts the same message again after the repeat window', function (): void {
        config(['heckler.submissions.repeat_window_minutes' => 60]);
        $user = user();
        submitReport([], $user);

        Carbon::setTestNow(Carbon::now()->addMinutes(61));

        expect(submitReport([], $user))->toBeInstanceOf(ReportModel::class);
    });

    it('refuses more links than submissions.max_links', function (): void {
        config(['heckler.submissions.max_links' => 2]);

        $errors = validationErrors(fn (): ReportModel => submitReport(['message' => 'See https://a.test and http://b.test and www.c.test please.']));

        expect($errors)->toBe(['message' => ['Please include at most 2 links.']])
            ->and(submitReport(['message' => 'See https://a.test and http://b.test please.']))->toBeInstanceOf(ReportModel::class);
    });
});
