<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Attachment;

use Illuminate\Contracts\Config\Repository;
use RefactorCircus\Heckler\Domains\Attachment\Exceptions\ImageSupportMissingException;
use RefactorCircus\Heckler\Domains\Attachment\Support\ImageSanitiser;
use RefactorCircus\Keystone\Support\ServiceProvider;

/**
 * Screenshots sent with a report: the model, storage, scanning and serving.
 */
class AttachmentServiceProvider extends ServiceProvider
{
    public function register(): void {}

    /**
     * @throws ImageSupportMissingException
     */
    public function boot(): void
    {
        $this->assertImageSupport();

        // The download route is off with Heckler itself, as well as with its routes switch.
        if ($this->package()->flag('enabled', true)) {
            $this->loadApiRoutesFrom(__DIR__.'/routes.php');
        }
    }

    /**
     * Attachments on with `strip_metadata` need GD to re-encode images.
     * Without it, fail the boot rather than store screenshots that still
     * carry their EXIF and GPS data. GD is asked of the bound
     * ImageSanitiser, so a test can bind one without it.
     *
     * @throws ImageSupportMissingException
     */
    private function assertImageSupport(): void
    {
        $config = $this->app->make(Repository::class);

        if (! (bool) $config->get('heckler.attachments.enabled', false) || ! (bool) $config->get('heckler.attachments.strip_metadata', true)) {
            return;
        }

        if (! $this->app->make(ImageSanitiser::class)->isSupported()) {
            throw ImageSupportMissingException::forStripping();
        }
    }
}
