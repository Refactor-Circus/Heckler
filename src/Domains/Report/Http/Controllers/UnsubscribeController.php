<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Http\Controllers;

use RefactorCircus\Heckler\Domains\Report\Http\Requests\UnsubscribeReportRequest;
use Symfony\Component\HttpFoundation\Response;

/**
 * The signed one-click unsubscribe link of notification mail: GET shows a
 * confirmation, POST withdraws consent for the report.
 */
final class UnsubscribeController
{
    /**
     * Stop status updates about one report (signed link from a notification).
     */
    public function __invoke(UnsubscribeReportRequest $request): Response
    {
        return $request->persist();
    }
}
