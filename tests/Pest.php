<?php

declare(strict_types=1);

use Illuminate\Container\Container;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Facade;
use Laravel\Mcp\Server\Testing\TestResponse;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Transport\FakeTransporter;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;
use RefactorCircus\Heckler\Domains\Report\Support\Pipeline;
use RefactorCircus\Heckler\Mcp\HecklerServer;
use RefactorCircus\Heckler\Support\Authorization\HecklerAbilities;
use RefactorCircus\Heckler\Tests\PennantTestCase;
use RefactorCircus\Heckler\Tests\TestCase;
use RefactorCircus\Keystone\Testing\FakePermissions;
use RefactorCircus\Keystone\Testing\McpTools;
use RefactorCircus\Keystone\Testing\Parity;

// Unit stays framework-free (testing/test-layers).
uses(TestCase::class)->in('Feature');
uses(PennantTestCase::class)->in('Pennant');

/**
 * Lets a test boot the application again with config set before the
 * providers boot, for what Heckler reads only at boot:
 *
 *     uses(RebootsWithConfig::class);
 *
 *     $this->rebootWith(['heckler.mcp.web.enabled' => false]);
 */
trait RebootsWithConfig
{
    /** @var array<string, mixed> */
    private static array $bootConfig = [];

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        foreach (self::$bootConfig as $key => $value) {
            $app['config']->set($key, $value);
        }
    }

    /**
     * @param  array<string, mixed>  $config
     */
    protected function rebootWith(array $config): void
    {
        self::$bootConfig = $config;

        try {
            $this->refreshApplication();
        } finally {
            self::$bootConfig = [];

            Container::setInstance($this->app);
            Facade::clearResolvedInstances();
            Facade::setFacadeApplication($this->app);
        }

        $this->cachedTestMigratorProcessors = [];
        $this->defineDatabaseMigrations();
    }
}

function user(string $name = 'Ada Lovelace'): User
{
    return User::forceCreate(['name' => $name, 'email' => str($name)->slug().'@example.com', 'password' => 'secret']);
}

/**
 * A user holding every Heckler ability, as the built-in admin role does.
 */
function admin(string $name = 'Ada Lovelace', ?FakePermissions $permissions = null): User
{
    $user = user($name);
    $permissions ??= FakePermissions::install();

    foreach (array_keys(HecklerAbilities::ABILITIES) as $ability) {
        $permissions->grant($user, $ability);
    }

    return $user;
}

/**
 * A user holding what the built-in member role does.
 */
function member(string $name = 'Grace Hopper', ?FakePermissions $permissions = null): User
{
    $user = user($name);
    $permissions ??= FakePermissions::install();

    foreach (HecklerAbilities::MEMBER as $ability) {
        $permissions->grant($user, $ability);
    }

    return $user;
}

/**
 * Call a Heckler MCP tool as a client does, with its output schema checked.
 *
 * @param  class-string<Tool>  $tool
 * @param  array<string, mixed>  $arguments
 */
function mcpTool(string $tool, array $arguments = []): TestResponse
{
    return McpTools::call(HecklerServer::class, $tool, $arguments);
}

/**
 * The names of the tools a fresh context offers the signed-in user.
 *
 * @return list<string>
 */
function offeredTools(): array
{
    return (new HecklerServer(new FakeTransporter))->createContext()->tools()
        ->map(fn (mixed $tool): string => $tool instanceof Tool ? $tool->name() : (string) $tool)
        ->values()
        ->all();
}

/**
 * Actions missing from the JSON API or MCP.
 *
 * @return array<string, array<int, string>>
 */
function parityGaps(): array
{
    $root = dirname(__DIR__).'/src';

    // What only the pipeline does is no operation of the API. Later groups
    // list their internal actions here (filing, triage, sync, erasure).
    $internal = [
        // Called by the report's submit, and by the queued scan job.
        'StoreAttachmentsAction' => ['http', 'mcp'],
        'ScanAttachmentAction' => ['http', 'mcp'],
        // Run by the triage job.
        'TriageReportAction' => ['http', 'mcp'],
        // Run by the filing job.
        'FileReportAction' => ['http', 'mcp'],
        // Run by the webhook flow and heckler:sync.
        'SyncIssueAction' => ['http', 'mcp'],
        'ApplyIssueSnapshotAction' => ['http', 'mcp'],
        'ListStaleIssueKeysAction' => ['http', 'mcp'],
        // Privacy requests, run by heckler:export and heckler:forget.
        'ExportReporterAction' => ['http', 'mcp'],
        'ForgetReporterAction' => ['http', 'mcp'],
    ];

    return Parity::gaps($root.'/Domains/*/Actions/*.php', [
        'http' => $root.'/Domains/*/Http/Requests/*.php',
        'mcp' => $root.'/Domains/*/Mcp/Requests/*.php',
    ], $internal);
}

/**
 * A Jira REST response from tests/Fixtures/Jira, with overrides merged in.
 *
 * @param  array<array-key, mixed>  $overrides
 * @return array<array-key, mixed>
 */
function jiraFixture(string $name, array $overrides = []): array
{
    /** @var array<array-key, mixed> $fixture */
    $fixture = json_decode((string) file_get_contents(__DIR__.'/Fixtures/Jira/'.$name.'.json'), true, flags: JSON_THROW_ON_ERROR);

    return array_replace_recursive($fixture, $overrides);
}

/**
 * The bytes of a small image GD drew, as `png`, `jpeg` or `webp`, for
 * attachment uploads.
 */
function testImage(string $format = 'png', int $width = 4, int $height = 3): string
{
    $image = imagecreatetruecolor(max(1, $width), max(1, $height));
    imagefill($image, 0, 0, (int) imagecolorallocate($image, 200, 40, 40));

    ob_start();

    match ($format) {
        'jpeg' => imagejpeg($image),
        'webp' => imagewebp($image),
        default => imagepng($image),
    };

    return (string) ob_get_clean();
}

/**
 * Record what the actions hand to the pipeline instead of queueing it, and
 * return the recording: `$pipeline->triage` and `$pipeline->filing` list
 * the report references in the order they were handed over.
 */
function fakePipeline(): Pipeline
{
    $pipeline = new class extends Pipeline
    {
        /** @var list<string> */
        public array $triage = [];

        /** @var list<string> */
        public array $filing = [];

        public function dispatchTriage(ReportModel $report): void
        {
            $this->triage[] = $report->reference;
        }

        public function dispatchFiling(ReportModel $report): void
        {
            $this->filing[] = $report->reference;
        }
    };

    app()->instance(Pipeline::class, $pipeline);

    return $pipeline;
}
