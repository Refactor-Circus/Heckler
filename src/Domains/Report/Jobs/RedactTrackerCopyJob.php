<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use RefactorCircus\Heckler\Domains\Report\Jobs\Concerns\RunsOnThePipeline;
use RefactorCircus\Heckler\Domains\Tracker\Contracts\RedactsContent;
use RefactorCircus\Heckler\Domains\Tracker\Enums\TrackerCapability;
use RefactorCircus\Heckler\Domains\Tracker\Exceptions\TrackerRateLimitedException;
use RefactorCircus\Heckler\Domains\Tracker\Services\TrackerManager;
use RefactorCircus\Heckler\Domains\Tracker\Values\IssueBody;
use Throwable;

/**
 * Replace one tracker copy of an erased report with an erasure notice
 * (criterion 73, decision Q-7): the description of the issue Heckler
 * created, or, given a comment id, the comment it posted. The driver's
 * write guard checks the key is still in the target. The report is gone by
 * now, so the job carries the tracker name, the issue key and the comment
 * id: no text and no reporter. A rate limit releases it for as long as the
 * tracker asked.
 */
final class RedactTrackerCopyJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use RunsOnThePipeline;

    public const string NOTICE = 'This feedback was erased at the request of the person who sent it.';

    public function __construct(
        public string $tracker,
        public string $issueKey,
        public ?string $commentId = null,
    ) {
        $this->onThePipeline();
    }

    public function handle(TrackerManager $trackers): void
    {
        $driver = $trackers->driver($this->tracker);

        if (! $driver instanceof RedactsContent || ! $driver->supports(TrackerCapability::RedactsContent)) {
            return;
        }

        $notice = IssueBody::make()->paragraph(self::NOTICE);

        try {
            $this->commentId === null
                ? $driver->redactIssue($this->issueKey, $notice)
                : $driver->redactComment($this->issueKey, $this->commentId, $notice);
        } catch (TrackerRateLimitedException $e) {
            $this->release($e->retryAfterSeconds);
        }
    }

    /**
     * The copy could not be redacted after every try: log the issue key and
     * the exception's class, so the host can finish by hand.
     */
    public function failed(?Throwable $exception): void
    {
        Log::warning('Heckler could not redact an erased report\'s tracker copy.', [
            'tracker' => $this->tracker,
            'issue_key' => $this->issueKey,
            'comment' => $this->commentId !== null,
            'exception' => $exception === null ? null : $exception::class,
        ]);
    }
}
