<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use RefactorCircus\Heckler\Domains\Report\Enums\PublicStatus;
use RefactorCircus\Heckler\Domains\Report\Events\ReportConsentUpdatedActionEvent;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;
use RefactorCircus\Heckler\Domains\Report\Notifications\ReportStatusChangedNotification;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mime\Email;
use Workbench\App\Models\User as NotifiableUser;

/*
 * The mail's one-click unsubscribe (criterion 78, RFC 8058): the signed
 * `heckler.reports.unsubscribe` link and the List-Unsubscribe headers.
 */

function subscribedReport(): ReportModel
{
    $reporter = NotifiableUser::forceCreate(['name' => 'Ada Lovelace', 'email' => 'ada@example.com', 'password' => 'secret']);

    return ReportModel::factory()->filed()->consented()->by($reporter)->create(['contact_consent_at' => now()->subDay()]);
}

function unsubscribeUrl(ReportModel $report): string
{
    return URL::signedRoute('heckler.reports.unsubscribe', ['report' => $report->reference]);
}

it('mails the update with the RFC 8058 headers and a signed link to withdraw consent', function (): void {
    config(['mail.default' => 'array']);
    $report = subscribedReport();
    /** @var NotifiableUser $reporter */
    $reporter = $report->findReporter();

    $reporter->notifyNow(new ReportStatusChangedNotification($report, PublicStatus::Planned), ['mail']);

    $messages = app('mailer')->getSymfonyTransport()->messages();
    expect($messages)->toHaveCount(1);

    $sent = $messages->first();
    expect($sent)->toBeInstanceOf(SentMessage::class);
    $email = $sent->getOriginalMessage();
    expect($email)->toBeInstanceOf(Email::class);

    $unsubscribe = $email->getHeaders()->get('List-Unsubscribe')?->getBodyAsString();
    $link = trim((string) $unsubscribe, '<>');

    expect($email->getHeaders()->get('List-Unsubscribe-Post')?->getBodyAsString())->toBe('List-Unsubscribe=One-Click')
        ->and($unsubscribe)->toStartWith('<')->toEndWith('>')
        ->and($link)->toContain('/reports/'.$report->reference.'/unsubscribe')->toContain('signature=')
        ->and($email->getTo()[0]->getAddress())->toBe('ada@example.com')
        ->and($email->getSubject())->toContain($report->reference)->toContain('Planned')
        ->and((string) $email->getHtmlBody())->toContain(e($link));

    // The header's link is the one-click POST that withdraws consent.
    $this->post($link, ['List-Unsubscribe' => 'One-Click'])->assertOk();

    expect($report->fresh()->contact_consent)->toBeFalse();
});

it('shows a confirmation on GET and changes nothing', function (): void {
    $report = subscribedReport();

    $this->get(unsubscribeUrl($report))
        ->assertOk()
        ->assertSee($report->reference)
        ->assertSee('Stop updates')
        ->assertSee('method="post"', false);

    $this->getJson(unsubscribeUrl($report))
        ->assertOk()
        ->assertExactJson(['data' => ['reference' => $report->reference, 'contact_consent' => true]]);

    expect($report->fresh()->contact_consent)->toBeTrue();
});

it('withdraws consent on POST through the consent action, with no one signed in', function (): void {
    Event::fake([ReportConsentUpdatedActionEvent::class]);
    $report = subscribedReport();

    $this->postJson(unsubscribeUrl($report))
        ->assertOk()
        ->assertExactJson(['data' => ['reference' => $report->reference, 'contact_consent' => false]]);

    expect($report->fresh())
        ->contact_consent->toBeFalse()
        ->contact_consent_at->toBeGreaterThan(now()->subMinute());
    Event::assertDispatchedTimes(ReportConsentUpdatedActionEvent::class, 1);
});

it('has no further effect once consent is withdrawn', function (): void {
    Event::fake([ReportConsentUpdatedActionEvent::class]);
    $report = subscribedReport();
    $url = unsubscribeUrl($report);

    $this->post($url)->assertOk()->assertSee('You will not get any more updates');
    $withdrawnAt = $report->fresh()->contact_consent_at;

    $this->travel(5)->minutes();
    $this->post($url)->assertOk();

    expect($report->fresh()->contact_consent_at?->equalTo($withdrawnAt))->toBeTrue();
    Event::assertDispatchedTimes(ReportConsentUpdatedActionEvent::class, 1);
});

it('refuses a link that is unsigned, tampered with or signed for another report', function (): void {
    $report = subscribedReport();
    $other = ReportModel::factory()->filed()->consented()->create();

    $this->post(route('heckler.reports.unsubscribe', ['report' => $report->reference]))->assertForbidden();
    $this->post(unsubscribeUrl($report).'0')->assertForbidden();
    $this->post(str_replace($report->reference, $other->reference, unsubscribeUrl($report)))->assertForbidden();

    expect($report->fresh()->contact_consent)->toBeTrue()
        ->and($other->fresh()->contact_consent)->toBeTrue();
});

it('answers 404 for a signed link to a report that is gone', function (): void {
    $report = subscribedReport();
    $url = unsubscribeUrl($report);
    $report->delete();

    $this->postJson($url)->assertNotFound();
});
