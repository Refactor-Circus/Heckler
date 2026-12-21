<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use RefactorCircus\Heckler\Domains\Report\Actions\UpdateContactConsentAction;
use RefactorCircus\Heckler\Domains\Report\Data\UpdateContactConsentData;
use RefactorCircus\Heckler\Domains\Report\Events\ReportConsentUpdatedActionEvent;
use RefactorCircus\Heckler\Domains\Report\Events\ReportConsentUpdatingActionEvent;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;

/*
 * Giving and withdrawing consent to be contacted (criterion 24).
 */

it('lets the owner withdraw consent at any time, recording when', function (): void {
    Event::fake([ReportConsentUpdatingActionEvent::class, ReportConsentUpdatedActionEvent::class]);
    $owner = user();
    $report = ReportModel::factory()->filed()->consented()->by($owner)->create(['contact_consent_at' => Carbon::now()->subDay()]);
    Carbon::setTestNow(Carbon::parse('2026-12-18 12:00:00'));

    app(UpdateContactConsentAction::class)->execute($report, UpdateContactConsentData::from(['contact_consent' => false]), $owner);

    expect($report->fresh())
        ->contact_consent->toBeFalse()
        ->contact_consent_at->toEqual(Carbon::parse('2026-12-18 12:00:00'));

    Event::assertDispatched(ReportConsentUpdatingActionEvent::class, fn (ReportConsentUpdatingActionEvent $event): bool => $event->reportId === $report->id && ! $event->contactConsent);
    Event::assertDispatched(ReportConsentUpdatedActionEvent::class, fn (ReportConsentUpdatedActionEvent $event): bool => $event->reference === $report->reference && ! $event->contactConsent);
});

it('lets the owner give consent later', function (): void {
    $owner = user();
    $report = ReportModel::factory()->by($owner)->create();

    app(UpdateContactConsentAction::class)->execute($report, UpdateContactConsentData::from(['contact_consent' => true]), $owner);

    expect($report->fresh())->contact_consent->toBeTrue()->contact_consent_at->not->toBeNull();
});

it('refuses anyone but the owner, even an admin', function (): void {
    $report = ReportModel::factory()->consented()->by(user())->create();

    try {
        app(UpdateContactConsentAction::class)->execute($report, UpdateContactConsentData::from(['contact_consent' => false]), admin('Admin'));
        $this->fail('Consent was changed by someone else.');
    } catch (ValidationException $exception) {
        expect(array_keys($exception->errors()))->toBe(['report']);
    }

    expect($report->fresh()?->contact_consent)->toBeTrue();
});

it('needs a boolean', function (mixed $value): void {
    expect(fn (): UpdateContactConsentData => UpdateContactConsentData::from(['contact_consent' => $value]))->toThrow(ValidationException::class);
})->with([null, 'maybe', 2]);
