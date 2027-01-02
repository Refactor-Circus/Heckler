<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Listeners;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Notifiable;
use RefactorCircus\Heckler\Domains\Report\Enums\PublicStatus;
use RefactorCircus\Heckler\Domains\Report\Events\ReportDismissedActionEvent;
use RefactorCircus\Heckler\Domains\Report\Events\ReportPublicStatusChangedActionEvent;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;
use RefactorCircus\Heckler\Domains\Report\Notifications\ReportStatusChangedNotification;
use RefactorCircus\Heckler\Heckler;
use RefactorCircus\Heckler\Support\Tables;
use RefactorCircus\Keystone\Packages\PackageRegistry;

/**
 * Tell the reporter their report's public status changed (criterion 77):
 * on ReportPublicStatusChangedActionEvent, and on ReportDismissedActionEvent
 * when the dismissal carries a public note. It sends only while
 * `heckler.notifications.enabled` is on, the report has contact consent,
 * the new status is in `notifications.on`, and this report was not told
 * of this status before (`notified_statuses`, claimed in one locked
 * transaction so two deliveries never both send). A host notifier
 * (`Heckler::notifyUsing()`) that returns true sends its own message
 * instead (criterion 79); otherwise the reporter must resolve and use
 * `Notifiable`.
 */
final readonly class NotifyReporterListener
{
    public function __construct(
        private Repository $config,
        private Heckler $heckler,
    ) {}

    public function handle(ReportPublicStatusChangedActionEvent|ReportDismissedActionEvent $event): void
    {
        if ($event instanceof ReportDismissedActionEvent && ! $event->hasPublicNote) {
            return;
        }

        $report = ReportModel::query()->where('reference', $event->reference)->first();

        if ($report === null || ! $this->shouldNotify($report, $event->to) || ! $this->claim($report, $event->to)) {
            return;
        }

        if ($this->heckler->notifiedByHost($report, $event->from, $event->to)) {
            return;
        }

        $reporter = $report->findReporter();

        if ($reporter instanceof Model && in_array(Notifiable::class, class_uses_recursive($reporter), true)) {
            $reporter->notify(new ReportStatusChangedNotification($report, $event->to));
        }
    }

    private function shouldNotify(ReportModel $report, PublicStatus $to): bool
    {
        $statuses = $this->config->get('heckler.notifications.on', []);

        return app(PackageRegistry::class)->get('heckler')->active('feedback')
            && app(PackageRegistry::class)->get('heckler')->active('notifications')
            && $report->contact_consent
            && in_array($to->value, is_array($statuses) ? $statuses : [], true)
            && ! in_array($to->value, $report->notified_statuses ?? [], true);
    }

    /**
     * Record that this report was told of this status, unless another
     * delivery did first. Consent is read again under the lock, so a
     * withdrawal that just landed wins.
     */
    private function claim(ReportModel $report, PublicStatus $to): bool
    {
        return Tables::db()->transaction(function () use ($report, $to): bool {
            $locked = ReportModel::query()->whereKey($report->getKey())->lockForUpdate()->first();

            if ($locked === null || ! $locked->contact_consent || in_array($to->value, $locked->notified_statuses ?? [], true)) {
                return false;
            }

            $notified = $locked->notified_statuses ?? [];

            ReportModel::query()->whereKey($report->getKey())->toBase()->update([
                'notified_statuses' => json_encode([...$notified, $to->value], JSON_THROW_ON_ERROR),
            ]);

            return true;
        });
    }
}
