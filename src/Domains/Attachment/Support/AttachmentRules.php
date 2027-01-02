<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Attachment\Support;

use Illuminate\Contracts\Config\Repository;
use RefactorCircus\Keystone\Packages\PackageRegistry;

/**
 * The validation rules of the upload field, for the report's submit input
 * to reuse. While attachments are off the field is prohibited (a request
 * carrying files gets a 422, not silence). While on, it is an optional
 * list of at most `max_files` files of at most `max_kilobytes` each, with
 * an allowed extension. StoreAttachmentsAction then sniffs each file's
 * content, which these rules cannot prove.
 */
final class AttachmentRules
{
    /**
     * @return array<string, list<string>>
     */
    public static function forUpload(string $field = 'attachments'): array
    {
        $config = app(Repository::class);

        if (! app(PackageRegistry::class)->get('heckler')->active('attachments')) {
            return [$field => ['prohibited']];
        }

        $extensions = MimeSniffer::extensions((array) $config->get('heckler.attachments.mimes', []));

        return [
            $field => ['nullable', 'array', 'max:'.self::integer($config, 'max_files', 3)],
            $field.'.*' => [
                'file',
                'max:'.self::integer($config, 'max_kilobytes', 5120),
                'extensions:'.implode(',', $extensions === [] ? ['none'] : $extensions),
            ],
        ];
    }

    /**
     * A positive whole-number limit under `heckler.attachments`.
     */
    public static function integer(Repository $config, string $key, int $default): int
    {
        $value = $config->get('heckler.attachments.'.$key, $default);

        return is_numeric($value) && (int) $value > 0 ? (int) $value : $default;
    }
}
