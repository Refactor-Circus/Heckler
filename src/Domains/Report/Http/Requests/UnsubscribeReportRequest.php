<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Http\Requests;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use RefactorCircus\Heckler\Domains\Report\Actions\UpdateContactConsentAction;
use RefactorCircus\Heckler\Domains\Report\Data\UpdateContactConsentData;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;
use RefactorCircus\Heckler\Http\Requests\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The one-click unsubscribe link in a notification mail (criterion 78,
 * RFC 8058). It sits outside the auth group: the `signed` middleware is its
 * authentication, and the signature names one report. GET shows what a
 * POST would do; POST withdraws consent for that report through
 * UpdateContactConsentAction, as its sender. Once consent is withdrawn the
 * link has no further effect.
 */
final class UnsubscribeReportRequest extends Request
{
    private ?ReportModel $signedReport = null;

    /**
     * The signature authorises the request; no one is signed in.
     */
    public function authorize(): bool
    {
        return true;
    }

    public function persist(): Response
    {
        $report = $this->signedReport();

        if ($this->isMethod('POST') && $report->contact_consent) {
            $reporter = $report->findReporter();

            // A sender who is gone is told nothing anyway (criterion 77).
            if ($reporter !== null) {
                $report = app(UpdateContactConsentAction::class)->execute($report, new UpdateContactConsentData(contactConsent: false), $reporter);
            }
        }

        if ($this->expectsJson()) {
            return response()->json(['data' => ['reference' => $report->reference, 'contact_consent' => $report->contact_consent]]);
        }

        return response()->view('heckler::unsubscribe', [
            'reference' => $report->reference,
            'subscribed' => $report->contact_consent,
            'action' => $this->fullUrl(),
        ]);
    }

    private function signedReport(): ReportModel
    {
        $reference = $this->route('report');
        $reference = $reference instanceof ReportModel ? $reference->reference : $reference;

        return $this->signedReport ??= ReportModel::query()->where('reference', is_string($reference) ? $reference : '')->first()
            ?? throw (new ModelNotFoundException)->setModel(ReportModel::class);
    }
}
