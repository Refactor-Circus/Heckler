<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Data;

use Closure;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Http\UploadedFile;
use RefactorCircus\Heckler\Domains\Attachment\Support\AttachmentRules;
use RefactorCircus\Keystone\Data\Data;

/**
 * Input for SubmitReportAction: what the reporter said, where, and whether
 * they agree to be told about it.
 *
 * `server` is not input: it has no rule, so validated input never fills
 * it. The MCP request adds the serving server's name before building.
 */
final readonly class SubmitReportData extends Data
{
    public const int MAX_METADATA_KEYS = 10;

    public const string METADATA_KEY = '/^[a-z0-9_.-]{1,40}$/';

    /**
     * @param  array<string, string>|null  $metadata  at most 10 keys, each value a string of at most 200 characters
     * @param  list<UploadedFile>|null  $attachments  accepted only while `attachments.enabled` is on
     */
    public function __construct(
        public string $message,
        public ?string $type = null,
        public bool $contactConsent = false,
        public ?string $page = null,
        public ?array $metadata = null,
        public ?array $attachments = null,
        public ?string $server = null,
    ) {}

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        $config = app(Repository::class);
        $min = self::positive($config->get('heckler.submissions.message_min_length'), 10);
        $max = self::positive($config->get('heckler.submissions.message_max_length'), 5000);
        $types = array_keys((array) $config->get('heckler.types', []));

        return [
            'message' => ['required', 'string', 'max:'.$max, self::trimmedAtLeast($min)],
            'type' => ['sometimes', 'nullable', 'string', 'in:'.implode(',', $types)],
            'contact_consent' => ['sometimes', 'boolean'],
            'page' => ['sometimes', 'nullable', 'string', 'max:2048'],
            'metadata' => ['sometimes', 'nullable', 'array', 'max:'.self::MAX_METADATA_KEYS, self::metadataKeys()],
            'metadata.*' => ['string', 'max:200'],
            ...AttachmentRules::forUpload(),
        ];
    }

    /**
     * The message has at least `$min` characters once trimmed.
     *
     * @return Closure(string, mixed, Closure(string): mixed): void
     */
    private static function trimmedAtLeast(int $min): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($min): void {
            if (is_string($value) && mb_strlen(trim($value)) < $min) {
                $fail("The message must be at least {$min} characters.");
            }
        };
    }

    /**
     * Every metadata key is short, lower case and plain.
     *
     * @return Closure(string, mixed, Closure(string): mixed): void
     */
    private static function metadataKeys(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            foreach (is_array($value) ? array_keys($value) : [] as $key) {
                if (! is_string($key) || preg_match(self::METADATA_KEY, $key) !== 1) {
                    $fail('Metadata keys are 1 to 40 characters of a-z, 0-9, dot, dash or underscore.');

                    return;
                }
            }
        };
    }

    private static function positive(mixed $value, int $default): int
    {
        return is_numeric($value) && (int) $value > 0 ? (int) $value : $default;
    }
}
