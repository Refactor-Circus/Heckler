<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Support;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\Str;
use RefactorCircus\Heckler\Domains\Report\Data\SubmitReportData;
use RefactorCircus\Heckler\Heckler;
use RefactorCircus\Heckler\Support\Organization;
use RefactorCircus\Keystone\Support\Surface;

/**
 * Where a report was sent from: the surface (Keystone's `Surface`: `api`,
 * `web`, `mcp`, …), the MCP server that served the submit tool, the page
 * (without its query string and fragment while `context.page.strip_query`
 * is on), the user agent (while `context.capture_user_agent` is on) and the
 * reporter's organization, through `Heckler::organizationFor()`.
 *
 * The IP address is never read.
 */
final readonly class ReportContext
{
    public function __construct(
        public string $surface,
        public ?string $server,
        public ?string $page,
        public ?string $userAgent,
        public ?Organization $organization,
    ) {}

    public static function capture(SubmitReportData $data, Authenticatable $user): self
    {
        $config = app(Repository::class);
        $surface = app(Surface::class);

        $userAgent = (bool) $config->get('heckler.context.capture_user_agent', true)
            ? $surface->request()?->userAgent()
            : null;

        return new self(
            surface: Str::limit($surface->current(), 32, ''),
            server: self::clean($data->server, 191),
            page: self::page($data->page, (bool) $config->get('heckler.context.page.strip_query', true)),
            userAgent: self::clean($userAgent, 512),
            organization: app(Heckler::class)->organizationFor($user),
        );
    }

    /**
     * The page as stored: without its query string and fragment when
     * stripping, which often carry tokens.
     */
    public static function page(?string $page, bool $stripQuery = true): ?string
    {
        if ($page !== null && $stripQuery) {
            $page = Str::before(Str::before($page, '#'), '?');
        }

        return self::clean($page, 2048);
    }

    private static function clean(?string $value, int $limit): ?string
    {
        $value = $value === null ? '' : trim($value);

        return $value === '' ? null : Str::limit($value, $limit, '');
    }
}
