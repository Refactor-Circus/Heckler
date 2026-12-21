<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Data;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Validation\Rule;
use RefactorCircus\Heckler\Domains\Report\Enums\Flag;
use RefactorCircus\Heckler\Domains\Report\Enums\Priority;
use RefactorCircus\Heckler\Domains\Report\Enums\PublicStatus;
use RefactorCircus\Heckler\Domains\Report\Enums\ReportStatus;
use RefactorCircus\Heckler\Domains\Report\Enums\Sentiment;
use RefactorCircus\Keystone\Data\Data;
use RefactorCircus\Keystone\Pagination\Pagination;

/**
 * Input for ListReportsAction (criterion 27): which reports, filtered and
 * sorted, a cursor page at a time.
 *
 * `all` asks for every report rather than the caller's own; it and the
 * filters on what only the inbox shows (`INTERNAL_FILTERS`) need
 * `view-any`. `sort` is `submitted_at` (oldest first), `-submitted_at`
 * (newest first, the default), `age` (youngest first) or `-age` (oldest
 * first).
 */
final readonly class ListReportsData extends Data
{
    /**
     * The sort orders `sort` accepts.
     *
     * @var list<string>
     */
    public const array SORTS = ['submitted_at', '-submitted_at', 'age', '-age'];

    /**
     * Filters on what only `view-any` holders see.
     *
     * @var list<string>
     */
    public const array INTERNAL_FILTERS = ['status', 'flag', 'sentiment', 'priority', 'tracker', 'issue_key', 'older_than_hours', 'overdue'];

    public function __construct(
        public bool $all = false,
        public ?ReportStatus $status = null,
        public ?PublicStatus $publicStatus = null,
        public ?string $type = null,
        public ?Flag $flag = null,
        public ?Sentiment $sentiment = null,
        public ?Priority $priority = null,
        public ?string $tracker = null,
        public ?string $issueKey = null,
        public ?int $olderThanHours = null,
        public ?bool $overdue = null,
        public string $sort = '-submitted_at',
        public int $perPage = 25,
        public ?string $cursor = null,
    ) {}

    /**
     * How the list pages; its tool states the same limits.
     */
    public static function pagination(): Pagination
    {
        return Pagination::cursor(default: 25);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        $types = array_keys((array) app(Repository::class)->get('heckler.types', []));

        return [
            'all' => ['sometimes', 'boolean'],
            'status' => ['sometimes', 'nullable', Rule::enum(ReportStatus::class)],
            'public_status' => ['sometimes', 'nullable', Rule::enum(PublicStatus::class)],
            'type' => ['sometimes', 'nullable', 'string', 'in:'.implode(',', $types)],
            'flag' => ['sometimes', 'nullable', Rule::enum(Flag::class)],
            'sentiment' => ['sometimes', 'nullable', Rule::enum(Sentiment::class)],
            'priority' => ['sometimes', 'nullable', Rule::enum(Priority::class)],
            'tracker' => ['sometimes', 'nullable', 'string', 'max:32'],
            'issue_key' => ['sometimes', 'nullable', 'string', 'max:191'],
            'older_than_hours' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'overdue' => ['sometimes', 'nullable', 'boolean'],
            'sort' => ['sometimes', 'string', 'in:'.implode(',', self::SORTS)],
            ...self::pagination()->rules(),
        ];
    }

    /**
     * Whether the input asks for more than the caller's own reports, or
     * filters on what only the inbox shows.
     *
     * @param  array<array-key, mixed>  $input
     */
    public static function needsViewAny(array $input): bool
    {
        if (filter_var($input['all'] ?? false, FILTER_VALIDATE_BOOL)) {
            return true;
        }

        foreach (self::INTERNAL_FILTERS as $filter) {
            if (($input[$filter] ?? null) !== null && $input[$filter] !== '') {
                return true;
            }
        }

        return false;
    }
}
