<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use RefactorCircus\Heckler\Domains\Report\Enums\PublicStatus;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;
use RefactorCircus\Heckler\Heckler;
use Symfony\Component\Mime\Email;

/**
 * Tell a reporter their report's public status changed (criterion 78).
 *
 * It carries the reference, the type, the first 140 characters of the
 * reporter's own message, the new public status, the team's public note
 * and a link to the report in the host's UI (`Heckler::reportUrlUsing()`).
 * Never a tracker key or link, triage reasoning or anyone else's text.
 * Mail adds a signed one-click link that withdraws consent for this report
 * (`heckler.reports.unsubscribe`) and the RFC 8058 `List-Unsubscribe` and
 * `List-Unsubscribe-Post` headers. Queued; the report travels as its id.
 */
final class ReportStatusChangedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public const int EXCERPT_LENGTH = 140;

    public const string UNSUBSCRIBE_ROUTE = 'heckler.reports.unsubscribe';

    public const string VIEW = 'heckler::notifications.report-status-changed';

    /**
     * A report erased before the queue ran is not notified.
     */
    public bool $deleteWhenMissingModels = true;

    public function __construct(
        public ReportModel $report,
        public PublicStatus $status,
    ) {}

    /**
     * The channels in `heckler.notifications.channels`.
     *
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        $channels = app(Repository::class)->get('heckler.notifications.channels', ['mail', 'database']);

        return array_values(array_filter(is_array($channels) ? $channels : [$channels], fn (mixed $channel): bool => is_string($channel) && $channel !== ''));
    }

    public function toMail(object $notifiable): MailMessage
    {
        $content = $this->content();
        $unsubscribe = $this->unsubscribeUrl();

        $mail = (new MailMessage)
            ->subject("Your feedback {$content['reference']}: {$content['status_label']}")
            ->markdown(self::VIEW, [...$content, 'unsubscribe_url' => $unsubscribe]);

        if ($unsubscribe !== null) {
            $mail->withSymfonyMessage(function (Email $message) use ($unsubscribe): void {
                $message->getHeaders()->addTextHeader('List-Unsubscribe', "<{$unsubscribe}>");
                $message->getHeaders()->addTextHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
            });
        }

        return $mail;
    }

    /**
     * What the database channel stores: the same content as the mail.
     *
     * @return array{reference: string, type: string, type_label: string, excerpt: string, status: string, status_label: string, public_note: string|null, url: string|null}
     */
    public function toArray(object $notifiable): array
    {
        return $this->content();
    }

    /**
     * Everything the reporter is told, and nothing else.
     *
     * @return array{reference: string, type: string, type_label: string, excerpt: string, status: string, status_label: string, public_note: string|null, url: string|null}
     */
    public function content(): array
    {
        $label = app(Repository::class)->get("heckler.types.{$this->report->type}.label");

        return [
            'reference' => $this->report->reference,
            'type' => $this->report->type,
            'type_label' => is_string($label) && $label !== '' ? $label : Str::headline($this->report->type),
            'excerpt' => Str::limit(Str::squish($this->report->message), self::EXCERPT_LENGTH),
            'status' => $this->status->value,
            'status_label' => self::statusLabel($this->status),
            'public_note' => $this->report->public_note,
            'url' => app(Heckler::class)->reportUrl($this->report),
        ];
    }

    /**
     * The signed link that withdraws consent for this report, or null
     * while Heckler's routes are off.
     */
    public function unsubscribeUrl(): ?string
    {
        if (! Route::has(self::UNSUBSCRIBE_ROUTE)) {
            return null;
        }

        return URL::signedRoute(self::UNSUBSCRIBE_ROUTE, ['report' => $this->report->reference]);
    }

    public static function statusLabel(PublicStatus $status): string
    {
        return Str::ucfirst(str_replace('_', ' ', $status->value));
    }
}
