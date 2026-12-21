<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains;

use Illuminate\Support\ServiceProvider;
use RefactorCircus\Heckler\Domains\Attachment\AttachmentServiceProvider;
use RefactorCircus\Heckler\Domains\Report\ReportServiceProvider;
use RefactorCircus\Heckler\Domains\Sync\SyncServiceProvider;
use RefactorCircus\Heckler\Domains\Tracker\TrackerServiceProvider;
use RefactorCircus\Heckler\Domains\Triage\TriageServiceProvider;

/**
 * Registers every domain module's service provider.
 */
class DomainServiceProvider extends ServiceProvider
{
    /**
     * @var list<class-string<ServiceProvider>>
     */
    private const array PROVIDERS = [
        TrackerServiceProvider::class,
        AttachmentServiceProvider::class,
        TriageServiceProvider::class,
        ReportServiceProvider::class,
        SyncServiceProvider::class,
    ];

    public function register(): void
    {
        foreach (self::PROVIDERS as $provider) {
            $this->app->register($provider);
        }
    }
}
