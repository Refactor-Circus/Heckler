<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Database\Factories;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use RefactorCircus\Heckler\Domains\Report\Enums\Flag;
use RefactorCircus\Heckler\Domains\Report\Enums\Priority;
use RefactorCircus\Heckler\Domains\Report\Enums\ReportStatus;
use RefactorCircus\Heckler\Domains\Report\Enums\Sentiment;
use RefactorCircus\Heckler\Domains\Report\Enums\TriageOutcome;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;
use RefactorCircus\Heckler\Domains\Tracker\Enums\IssueResolution;
use RefactorCircus\Heckler\Domains\Tracker\Enums\IssueStateCategory;

/**
 * A bug report just received from the API. The public status is derived
 * by the model, as it is for every report.
 *
 * @extends Factory<ReportModel>
 */
final class ReportModelFactory extends Factory
{
    protected $model = ReportModel::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $message = 'The export button does nothing when I click it on the orders page.';

        return [
            'reference' => ReportModel::newReference(),
            'idempotency_key' => (string) Str::uuid(),
            'user_type' => (new User)->getMorphClass(),
            'user_id' => (string) fake()->unique()->numberBetween(100000, 999999),
            'type' => 'bug',
            'surface' => 'api',
            'page' => '/orders',
            'message' => $message,
            'message_hash' => ReportModel::hashMessage($message),
            'status' => ReportStatus::Received,
            'submitted_at' => Carbon::now(),
        ];
    }

    /**
     * Sent by the given user.
     */
    public function by(Authenticatable $user): static
    {
        return $this->state(fn (): array => [
            'user_type' => ReportModel::morphOf($user)['type'],
            'user_id' => ReportModel::morphOf($user)['id'],
        ]);
    }

    public function idea(): static
    {
        return $this->state(fn (): array => ['type' => 'idea']);
    }

    public function consented(): static
    {
        return $this->state(fn (): array => ['contact_consent' => true, 'contact_consent_at' => Carbon::now()]);
    }

    public function awaitingReview(): static
    {
        return $this->triaged()->state(fn (): array => ['status' => ReportStatus::AwaitingReview]);
    }

    public function flagged(): static
    {
        return $this->triaged()->state(fn (): array => ['status' => ReportStatus::Flagged, 'flag' => Flag::Spam]);
    }

    public function deferred(): static
    {
        return $this->triaged()->state(fn (): array => ['status' => ReportStatus::Deferred]);
    }

    public function failed(): static
    {
        return $this->state(fn (): array => ['status' => ReportStatus::Failed, 'attempts' => 3, 'last_error' => 'RuntimeException']);
    }

    /**
     * Filed as a new issue in the fake tracker, still open.
     */
    public function filed(): static
    {
        return $this->triaged()->state(fn (): array => [
            'status' => ReportStatus::Filed,
            'outcome' => TriageOutcome::New,
            'tracker' => 'fake',
            'issue_id' => (string) fake()->unique()->numberBetween(10000, 99999),
            'issue_key' => 'FAKE-'.fake()->unique()->numberBetween(1, 9999),
            'issue_state' => IssueStateCategory::Unstarted,
            'filed_at' => Carbon::now(),
            'synced_at' => Carbon::now(),
        ]);
    }

    /**
     * Filed as a comment on an issue that was already open.
     */
    public function duplicate(string $issueKey = 'FAKE-1'): static
    {
        return $this->filed()->state(fn (): array => [
            'outcome' => TriageOutcome::Duplicate,
            'issue_key' => $issueKey,
            'issue_comment_id' => (string) fake()->unique()->numberBetween(10000, 99999),
            'issue_state' => IssueStateCategory::Started,
        ]);
    }

    /**
     * Filed, and its issue is done.
     */
    public function resolved(): static
    {
        return $this->filed()->state(fn (): array => [
            'status' => ReportStatus::Resolved,
            'issue_state' => IssueStateCategory::Done,
            'issue_resolution' => IssueResolution::Completed,
            'resolved_at' => Carbon::now(),
        ]);
    }

    /**
     * What triage recorded.
     */
    private function triaged(): static
    {
        return $this->state(fn (): array => [
            'suggested_type' => 'bug',
            'sentiment' => Sentiment::Negative,
            'priority' => Priority::Normal,
            'summary' => 'Export button does nothing on the orders page',
            'reasoning' => 'A clear defect report with no matching open issue.',
            'decision' => ['outcome' => 'new', 'duplicate_of' => null, 'related_to' => null, 'by' => 'triage'],
            'triaged_at' => Carbon::now(),
            'attempts' => 1,
        ]);
    }
}
