<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use RefactorCircus\Heckler\Domains\Report\Jobs\RedactTrackerCopyJob;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;
use RefactorCircus\Heckler\Domains\Tracker\Enums\TrackerCapability;
use RefactorCircus\Heckler\Facades\Heckler;
use Workbench\App\Models\User as WorkbenchUser;

/*
 * `heckler:export {id} {--type=}` and `heckler:forget {id} {--type=}`
 * (criteria 73, 89), through their actions. `--type` defaults to the morph
 * class of auth.providers.users.model.
 */

beforeEach(function (): void {
    config(['auth.providers.users.model' => WorkbenchUser::class]);
});

it('prints the export of the default user type as JSON', function (): void {
    $report = ReportModel::factory()->create(['user_type' => (new WorkbenchUser)->getMorphClass(), 'user_id' => '7']);
    ReportModel::factory()->create(['user_type' => 'someone-else', 'user_id' => '7']);

    expect(Artisan::call('heckler:export', ['id' => '7']))->toBe(0);

    $document = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($document['reporter'])->toBe(['type' => WorkbenchUser::class, 'id' => '7'])
        ->and(array_column($document['reports'], 'reference'))->toBe([$report->reference]);
});

it('exports another user type with --type', function (): void {
    $report = ReportModel::factory()->create(['user_type' => 'customer', 'user_id' => '7']);

    Artisan::call('heckler:export', ['id' => '7', '--type' => 'customer']);

    expect(array_column(json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['reports'], 'reference'))->toBe([$report->reference]);
});

it('forgets a user and says which tracker copies are queued and which are left', function (): void {
    Storage::fake('local');
    Queue::fake();
    config(['heckler.filing.enabled' => true]);
    Heckler::fakeTracker([TrackerCapability::RedactsContent]);
    $type = (new WorkbenchUser)->getMorphClass();
    ReportModel::factory()->filed()->create(['user_type' => $type, 'user_id' => '7', 'issue_key' => 'FAKE-1']);
    ReportModel::factory()->duplicate('FAKE-2')->create(['user_type' => $type, 'user_id' => '7', 'issue_comment_id' => null]);
    $kept = ReportModel::factory()->create(['user_type' => 'customer', 'user_id' => '7']);

    $this->artisan('heckler:forget', ['id' => '7'])
        ->expectsOutputToContain('Deleted 2 report(s) and 0 attachment(s).')
        ->expectsOutputToContain('Queued for redaction in the tracker: FAKE-1.')
        ->expectsOutputToContain('Redact these issues in the tracker yourself: FAKE-2.')
        ->assertSuccessful();

    expect(ReportModel::query()->pluck('id')->all())->toBe([$kept->id]);
    Queue::assertPushed(RedactTrackerCopyJob::class, 1);
});

it('refuses an id that is too long', function (string $command): void {
    $this->artisan($command, ['id' => str_repeat('9', 192)])->assertExitCode(2);
})->with(['heckler:export', 'heckler:forget']);
