<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Attachment\Resources;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Http\Request;
use Illuminate\JsonSchema\Types\Type;
use RefactorCircus\Heckler\Domains\Attachment\Enums\ScanStatus;
use RefactorCircus\Heckler\Domains\Attachment\Models\AttachmentModel;
use RefactorCircus\Keystone\Http\Resources\JsonResource;

/**
 * A file sent with a report: its sanitised name, sniffed type, size and
 * scan status. Never its path or disk; the file itself is downloaded from
 * `heckler.attachments.show`, under its report.
 *
 * @mixin AttachmentModel
 */
final class AttachmentResource extends JsonResource
{
    /**
     * @return array<string, Type>
     */
    public static function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()->description('The attachment id, within its report.')->required(),
            'name' => $schema->string()->required(),
            'mime' => $schema->string()->description('The type sniffed from the content.')->required(),
            'size' => $schema->integer()->description('Bytes.')->required(),
            'scan_status' => $schema->string()->enum(array_column(ScanStatus::cases(), 'value'))->required(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var AttachmentModel $attachment */
        $attachment = $this->resource;

        return [
            'id' => $attachment->id,
            'name' => $attachment->name,
            'mime' => $attachment->mime,
            'size' => $attachment->size,
            'scan_status' => $attachment->scan_status->value,
        ];
    }
}
