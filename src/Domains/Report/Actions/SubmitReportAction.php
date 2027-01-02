<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Actions;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RefactorCircus\Heckler\Domains\Attachment\Actions\StoreAttachmentsAction;
use RefactorCircus\Heckler\Domains\Attachment\Models\AttachmentModel;
use RefactorCircus\Heckler\Domains\Report\Data\SubmitReportData;
use RefactorCircus\Heckler\Domains\Report\Enums\ReportStatus;
use RefactorCircus\Heckler\Domains\Report\Events\ReportSubmittedActionEvent;
use RefactorCircus\Heckler\Domains\Report\Events\ReportSubmittingActionEvent;
use RefactorCircus\Heckler\Domains\Report\Events\ReportSubmittingFailedActionEvent;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;
use RefactorCircus\Heckler\Domains\Report\Support\ReportContext;
use RefactorCircus\Heckler\Support\Organization;
use RefactorCircus\Heckler\Support\Redaction\Redactor;
use RefactorCircus\Heckler\Support\Tables;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

/**
 * Store a signed-in user's feedback (criterion 13) behind the abuse guards
 * every surface shares (criterion 14): the per-user and per-organization
 * rates, the repeat of a recent message and too many links, each a
 * validation error on `message`.
 *
 * The report starts `received`, with a reference, an idempotency key, the
 * trimmed message, its context and any attachments, all in one
 * transaction. The pipeline starts from the finished event.
 */
final class SubmitReportAction extends Action
{
    public const string FIELD = 'message';

    public function __construct(
        private readonly Repository $config,
        private readonly Redactor $redactor,
        private readonly StoreAttachmentsAction $storeAttachments,
    ) {}

    /**
     * @throws ValidationException
     */
    protected function handle(SubmitReportData $data, Authenticatable $user): ReportModel
    {
        $type = $this->type($data->type);

        $announced = [$type, $data->contactConsent, count($data->attachments ?? [])];

        ReportSubmittingActionEvent::dispatch(...$announced);

        try {
            $report = $this->perform($data, $user, $type);
        } catch (Throwable $exception) {
            ReportSubmittingFailedActionEvent::dispatch($exception, ...$announced);

            throw $exception;
        }

        ReportSubmittedActionEvent::dispatch($report->id, $report->reference);

        return $report;
    }

    private function perform(SubmitReportData $data, Authenticatable $user, string $type): ReportModel
    {
        $message = trim($data->message);
        $context = ReportContext::capture($data, $user);
        $reporter = ReportModel::morphOf($user);
        $hash = ReportModel::hashMessage($message);

        $this->guardLinks($message);
        $this->guardRepeat($reporter, $hash);
        $limits = $this->guardRates($reporter, $context->organization);

        /** @var array<int, AttachmentModel> $stored */
        $stored = [];

        try {
            $report = Tables::db()->transaction(function () use ($data, $message, $hash, $type, $context, $reporter, &$stored): ReportModel {
                $report = ReportModel::query()->create([
                    'reference' => ReportModel::newReference(),
                    'idempotency_key' => (string) Str::uuid(),
                    'user_type' => $reporter['type'],
                    'user_id' => $reporter['id'],
                    'organization_type' => $context->organization?->type,
                    'organization_id' => $context->organization?->id,
                    'type' => $type,
                    'surface' => $context->surface,
                    'server' => $context->server,
                    'user_agent' => $context->userAgent,
                    'message_hash' => $hash,
                    'contact_consent' => $data->contactConsent,
                    'contact_consent_at' => $data->contactConsent ? Carbon::now() : null,
                    'status' => ReportStatus::Received,
                    'submitted_at' => Carbon::now(),
                    ...$this->redacted($message, $context->page, $data->metadata),
                ]);

                // Last, so nothing written after it can roll back over files.
                $stored = $this->storeAttachments->execute($report->id, $this->files($data->attachments))->all();

                return $report;
            });
        } catch (Throwable $exception) {
            // The rows rolled back with the report; their files did not.
            foreach ($stored as $attachment) {
                Storage::disk($attachment->disk)->delete($attachment->path);
            }

            throw $exception;
        }

        foreach ($limits as $key => $decaySeconds) {
            RateLimiter::hit($key, $decaySeconds);
        }

        return $report;
    }

    /**
     * The message, page and metadata as stored, and how many redactions
     * were found in them. They are replaced only while `redaction.at_rest`
     * is on; otherwise the reporter's own text is kept and redacted before
     * it leaves (the prompt, the tracker), and only the count is stored.
     *
     * @param  array<string, string>|null  $metadata
     * @return array{message: string, page: string|null, metadata: array<string, string>|null, redactions: int}
     */
    private function redacted(string $message, ?string $page, ?array $metadata): array
    {
        $atRest = (bool) $this->config->get('heckler.redaction.at_rest', false);
        $count = 0;

        $redact = function (string $text, string $field) use ($atRest, &$count): string {
            $redacted = $this->redactor->redact($text, $field);
            $count += $redacted->count;

            return $atRest ? $redacted->text : $text;
        };

        $message = $redact($message, 'message');
        $page = $page === null ? null : $redact($page, 'page');

        foreach ($metadata ?? [] as $key => $value) {
            $metadata[$key] = $redact($value, 'metadata.'.$key);
        }

        return ['message' => $message, 'page' => $page, 'metadata' => $metadata, 'redactions' => min($count, 65535)];
    }

    /**
     * The reporter's type, or `submissions.default_type`.
     */
    private function type(?string $type): string
    {
        if ($type !== null && $type !== '') {
            return $type;
        }

        $default = $this->config->get('heckler.submissions.default_type', 'other');

        return is_string($default) && $default !== '' ? $default : 'other';
    }

    /**
     * @throws ValidationException
     */
    private function guardLinks(string $message): void
    {
        $max = $this->integer('submissions.max_links', 5);

        if (preg_match_all('~\b(?:https?://|www\.)~i', $message) > $max) {
            throw ValidationException::withMessages([self::FIELD => "Please include at most {$max} links."]);
        }
    }

    /**
     * The same user sent the same message (lower case, whitespace
     * squished) within `submissions.repeat_window_minutes`.
     *
     * @param  array{type: string, id: string}  $reporter
     *
     * @throws ValidationException
     */
    private function guardRepeat(array $reporter, string $hash): void
    {
        $minutes = $this->integer('submissions.repeat_window_minutes', 60);

        $repeated = ReportModel::query()
            ->where('user_type', $reporter['type'])
            ->where('user_id', $reporter['id'])
            ->where('message_hash', $hash)
            ->where('submitted_at', '>=', Carbon::now()->subMinutes($minutes))
            ->exists();

        if ($repeated) {
            throw ValidationException::withMessages([self::FIELD => 'We already have this report.']);
        }
    }

    /**
     * Refuse a reporter, or their organization, over its rate, and return
     * the limiter keys to hit once the report is stored.
     *
     * @param  array{type: string, id: string}  $reporter
     * @return array<string, int> limiter key => decay seconds
     *
     * @throws ValidationException
     */
    private function guardRates(array $reporter, ?Organization $organization): array
    {
        $limits = [
            'user' => [$reporter['type'], $reporter['id']],
            'organization' => $organization === null ? null : [$organization->type, $organization->id],
        ];

        $keys = [];

        foreach ($limits as $scope => $morph) {
            if ($morph === null) {
                continue;
            }

            $max = $this->integer("rate_limit.per_{$scope}.max", $scope === 'user' ? 5 : 50);
            $decay = $this->integer("rate_limit.per_{$scope}.decay_seconds", 3600);
            $key = 'heckler:submit:'.$scope.':'.hash('sha256', implode('|', $morph));

            if (RateLimiter::tooManyAttempts($key, $max)) {
                $wait = (int) ceil(RateLimiter::availableIn($key) / 60);

                throw ValidationException::withMessages([self::FIELD => $scope === 'user'
                    ? "You have sent a lot of feedback recently. Please try again in {$wait} minutes."
                    : "Your organization has sent a lot of feedback recently. Please try again in {$wait} minutes."]);
            }

            $keys[$key] = $decay;
        }

        return $keys;
    }

    /**
     * @param  array<array-key, mixed>|null  $attachments
     * @return list<UploadedFile>
     */
    private function files(?array $attachments): array
    {
        return array_values(array_filter($attachments ?? [], fn (mixed $file): bool => $file instanceof UploadedFile));
    }

    private function integer(string $key, int $default): int
    {
        $value = $this->config->get('heckler.'.$key);

        return is_numeric($value) && (int) $value >= 0 ? (int) $value : $default;
    }
}
