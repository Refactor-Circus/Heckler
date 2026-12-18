<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Attachment\Http\Controllers;

use RefactorCircus\Heckler\Domains\Attachment\Http\Requests\ShowAttachmentRequest;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class AttachmentController
{
    /**
     * Download a file sent with a report.
     *
     * @response StreamedResponse
     */
    public function show(ShowAttachmentRequest $request): StreamedResponse
    {
        return $request->persist();
    }
}
