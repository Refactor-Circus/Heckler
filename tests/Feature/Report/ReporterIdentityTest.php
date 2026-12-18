<?php

declare(strict_types=1);

use RefactorCircus\Heckler\Domains\Report\Actions\FileReportAction;
use RefactorCircus\Heckler\Domains\Report\Enums\ReportStatus;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;
use RefactorCircus\Heckler\Domains\Report\Support\Pseudonym;
use RefactorCircus\Heckler\Domains\Triage\Data\TriageDecision;
use RefactorCircus\Heckler\Exceptions\PseudonymKeyMissingException;
use RefactorCircus\Heckler\Facades\Heckler;

/*
 * What the tracker learns of the reporter (criterion 72): nothing, a
 * stable pseudonym, or their name and email read at filing time; and the
 * organization's display name.
 */

beforeEach(function (): void {
    $this->tracker = Heckler::fakeTracker();
    $this->reporter = user('Ada Lovelace');
    $this->report = ReportModel::factory()->awaitingReview()->by($this->reporter)->create(['status' => ReportStatus::Filing]);
});

/**
 * The text of the issue the test's report was filed as.
 */
function filedText(): string
{
    return test()->tracker->created()[0]->body->toPlainText();
}

it('leaves the reporter out with none', function (): void {
    config(['heckler.tracker.include_reporter' => 'none']);

    app(FileReportAction::class)->execute($this->report, new TriageDecision(summary: 'Export'));

    expect(filedText())->not->toContain('Reporter')->not->toContain('Ada')->not->toContain('ada-lovelace@example.com');
});

it('sends a stable HMAC of the user morph keyed by the pseudonym key, never app.key', function (): void {
    config(['heckler.tracker.include_reporter' => 'pseudonymous', 'heckler.pseudonym_key' => 'pseudonym-key-1']);
    $expected = hash_hmac('sha256', $this->reporter->getMorphClass().':'.$this->reporter->getKey(), 'pseudonym-key-1');

    app(FileReportAction::class)->execute($this->report, new TriageDecision(summary: 'Export'));

    expect(filedText())->toContain('Reporter: '.$expected)->not->toContain('Ada')
        ->and(app(Pseudonym::class)->for($this->report->user_type, $this->report->user_id))->toBe($expected);

    config(['app.key' => 'base64:'.base64_encode(str_repeat('b', 32))]);

    expect(app(Pseudonym::class)->for($this->report->user_type, $this->report->user_id))->toBe($expected);
});

it('refuses to write without a pseudonym key, naming the env var', function (): void {
    config(['heckler.tracker.include_reporter' => 'pseudonymous', 'heckler.pseudonym_key' => null]);

    expect(fn () => app(FileReportAction::class)->execute($this->report, new TriageDecision(summary: 'Export')))
        ->toThrow(PseudonymKeyMissingException::class, 'HECKLER_PSEUDONYM_KEY');

    $this->tracker->assertNothingWritten();
    expect($this->report->fresh()->status)->toBe(ReportStatus::Filing);
});

it('sends the configured attributes with identity, read at filing time and never stored', function (): void {
    config(['heckler.tracker.include_reporter' => 'identity']);

    app(FileReportAction::class)->execute($this->report, new TriageDecision(summary: 'Export'));

    expect(filedText())->toContain('Reporter: Ada Lovelace, ada-lovelace@example.com')
        ->and(json_encode($this->report->fresh()->getAttributes()))->not->toContain('ada-lovelace@example.com')->not->toContain('Ada Lovelace');
});

it('renders a deleted reporter as "—" with identity', function (): void {
    config(['heckler.tracker.include_reporter' => 'identity']);
    $this->reporter->delete();

    app(FileReportAction::class)->execute($this->report, new TriageDecision(summary: 'Export'));

    expect(filedText())->toContain('Reporter: —');
});

it('reads only the attributes heckler.reporter.attributes names', function (): void {
    config(['heckler.tracker.include_reporter' => 'identity', 'heckler.reporter.attributes' => ['name']]);

    app(FileReportAction::class)->execute($this->report, new TriageDecision(summary: 'Export'));

    expect(filedText())->toContain('Reporter: Ada Lovelace')->not->toContain('ada-lovelace@example.com');
});

it('sends the organization\'s display name through organizationUsing, unless include_organization is off', function (bool $include): void {
    config(['heckler.tracker.include_reporter' => 'none', 'heckler.tracker.include_organization' => $include]);
    Heckler::organizationUsing(fn (): array => ['type' => 'team', 'id' => 7, 'name' => 'Acme Ltd']);

    app(FileReportAction::class)->execute($this->report, new TriageDecision(summary: 'Export'));

    $include
        ? expect(filedText())->toContain('Organization: Acme Ltd')
        : expect(filedText())->not->toContain('Organization')->not->toContain('Acme');
})->with(['on' => true, 'off' => false]);
