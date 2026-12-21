<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\ResourceResponse;
use Illuminate\Pagination\CursorPaginator;
use RefactorCircus\Heckler\Domains\Report\Http\Requests\ApproveReportRequest;
use RefactorCircus\Heckler\Domains\Report\Http\Requests\DismissReportRequest;
use RefactorCircus\Heckler\Domains\Report\Http\Requests\IndexReportRequest;
use RefactorCircus\Heckler\Domains\Report\Http\Requests\RetryReportRequest;
use RefactorCircus\Heckler\Domains\Report\Http\Requests\ShowReportRequest;
use RefactorCircus\Heckler\Domains\Report\Http\Requests\StoreReportRequest;
use RefactorCircus\Heckler\Domains\Report\Http\Requests\UpdateReportConsentRequest;
use RefactorCircus\Heckler\Domains\Report\Resources\ReportResource;

/**
 * The `@response` types name the payload each request's `persist()` builds,
 * for an OpenAPI document: the first docblock line is the operation's summary.
 */
final class ReportController
{
    /**
     * List your feedback reports, or with view-any and `all`, every report.
     *
     * @response AnonymousResourceCollection<CursorPaginator<ReportResource>>
     */
    public function index(IndexReportRequest $request): JsonResponse
    {
        return $request->persist();
    }

    /**
     * Send feedback: JSON, or multipart/form-data when it carries attachments.
     *
     * @response JsonResponse<ResourceResponse<ReportResource>, 201>
     */
    public function store(StoreReportRequest $request): JsonResponse
    {
        return $request->persist();
    }

    /**
     * Show a feedback report.
     *
     * @response ReportResource
     */
    public function show(ShowReportRequest $request): JsonResponse
    {
        return $request->persist();
    }

    /**
     * Give or withdraw your consent to hear about a report's status.
     *
     * @response ReportResource
     */
    public function consent(UpdateReportConsentRequest $request): JsonResponse
    {
        return $request->persist();
    }

    /**
     * Approve a report for filing, with any overrides.
     *
     * @response JsonResponse<ResourceResponse<ReportResource>, 202>
     */
    public function approve(ApproveReportRequest $request): JsonResponse
    {
        return $request->persist();
    }

    /**
     * Send a deferred, failed or stuck report back through the pipeline.
     *
     * @response JsonResponse<ResourceResponse<ReportResource>, 202>
     */
    public function retry(RetryReportRequest $request): JsonResponse
    {
        return $request->persist();
    }

    /**
     * Dismiss a report without filing it.
     *
     * @response ReportResource
     */
    public function dismiss(DismissReportRequest $request): JsonResponse
    {
        return $request->persist();
    }
}
