<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Tests;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Laravel\Ai\AiServiceProvider;
use Laravel\Mcp\Server\McpServiceProvider;
use Laravel\Passport\PassportServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;
use RefactorCircus\Cortex\CortexServiceProvider;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use RefactorCircus\Heckler\HecklerServiceProvider;
use RefactorCircus\Impex\ImpexServiceProvider;
use RefactorCircus\Keen\KeenServiceProvider;
use RuntimeException;

abstract class TestCase extends Orchestra
{
    /**
     * The RSA key pair Passport signs and checks access tokens with, made
     * once per process (`passport:keys` writes one to storage/).
     *
     * @var array{private: string, public: string}|null
     */
    private static ?array $passportKeys = null;

    /**
     * Heckler with what it stands on: Passport (whose `auth:api` guards its
     * JSON API and MCP route by default), laravel/mcp, the AI SDK, Keen (the
     * audit log), Impex (which receives tracker webhooks) and Cortex (which
     * serves the triage agent's prompt).
     *
     * @return array<int, class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [
            PassportServiceProvider::class,
            AiServiceProvider::class,
            McpServiceProvider::class,
            KeenServiceProvider::class,
            ImpexServiceProvider::class,
            CortexServiceProvider::class,
            HecklerServiceProvider::class,
        ];
    }

    /**
     * No test reaches a real tracker or model: an unfaked HTTP request
     * fails the test.
     */
    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    /**
     * Cortex's owner migration refuses to roll back while two agents share a
     * slug, and Testbench rolls back after every test, so the agents go
     * first.
     */
    protected function tearDown(): void
    {
        if ($this->app !== null && Schema::hasTable((new VirtualAgentModel)->getTable())) {
            VirtualAgentModel::query()->delete();
        }

        parent::tearDown();
    }

    /**
     * Sign the user in as a host's browser is: to the session and, through
     * the Passport cookie, to the API's `api` guard (`auth:api`). A named
     * guard signs in to that guard alone.
     *
     * @param  string|null  $guard
     */
    public function be(Authenticatable $user, $guard = null): static
    {
        parent::be($user, $guard);

        if ($guard === null) {
            $this->app?->make(AuthFactory::class)->guard('api')->setUser($user);
        }

        return $this;
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing.foreign_key_constraints', true);
        $app['config']->set('cache.default', 'array');
        $app['config']->set('impex.cache.store', 'array');
        $app['config']->set('filesystems.default', 'local');

        // Passport's install: the API's `auth:api` guard on the `passport`
        // driver, and the keys `passport:keys` would write.
        $keys = self::passportKeys();
        $app['config']->set('auth.guards.api', ['driver' => 'passport', 'provider' => 'users']);
        $app['config']->set('passport.private_key', $keys['private']);
        $app['config']->set('passport.public_key', $keys['public']);
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->loadLaravelMigrations();

        foreach (['keen', 'impex', 'cortex'] as $package) {
            $this->loadMigrationsFrom(dirname(__DIR__).'/vendor/refactor-circus/'.$package.'/database/migrations');
        }

        $this->loadMigrationsFrom(dirname(__DIR__).'/database/migrations');
    }

    /**
     * @return array{private: string, public: string}
     */
    private static function passportKeys(): array
    {
        if (self::$passportKeys !== null) {
            return self::$passportKeys;
        }

        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $details = $key === false ? false : openssl_pkey_get_details($key);

        if ($key === false || $details === false || ! openssl_pkey_export($key, $private) || ! is_string($private) || ! is_string($details['key'] ?? null)) {
            throw new RuntimeException('Could not make an RSA key pair for Passport: '.openssl_error_string());
        }

        return self::$passportKeys = ['private' => $private, 'public' => $details['key']];
    }
}
