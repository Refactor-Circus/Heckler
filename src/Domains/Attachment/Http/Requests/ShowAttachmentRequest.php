<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Attachment\Http\Requests;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Storage;
use RefactorCircus\Heckler\Domains\Attachment\Models\AttachmentModel;
use RefactorCircus\Heckler\Http\Requests\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Download one attachment of a report (criterion 31): the report's sender
 * or a `view-any` holder may (a stranger gets 404), as the attachment
 * policy allows: an infected file never, a pending or unscanned one to
 * `view-any` holders only.
 *
 * The file streams from its private disk as a download, with the type
 * sniffed when it was stored, `nosniff` and `no-store`, so a browser never
 * renders it in the page or keeps a copy.
 */
final class ShowAttachmentRequest extends Request
{
    private ?AttachmentModel $resolvedAttachment = null;

    public function authorize(): bool
    {
        return parent::authorize()
            && $this->allows('view', $this->visibleReport())
            && $this->allows('view', $this->attachment());
    }

    public function persist(): StreamedResponse
    {
        $attachment = $this->attachment();

        return Storage::disk($attachment->disk)->download($attachment->path, $attachment->name, [
            'Content-Type' => $attachment->mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * The attachment the route names, of the report the route names; any
     * other answers as not found.
     */
    private function attachment(): AttachmentModel
    {
        $id = $this->route('attachment');
        $id = $id instanceof AttachmentModel ? $id->id : $id;

        return $this->resolvedAttachment ??= AttachmentModel::query()
            ->where('report_id', $this->visibleReport()->id)
            ->whereKey(is_string($id) ? $id : '')
            ->firstOr(fn () => throw (new ModelNotFoundException)->setModel(AttachmentModel::class));
    }
}
