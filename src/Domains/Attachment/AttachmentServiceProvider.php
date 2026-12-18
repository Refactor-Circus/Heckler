<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Attachment;

use RefactorCircus\Keystone\Support\ServiceProvider;

/**
 * Screenshots sent with a report: the model, storage, scanning and serving.
 */
class AttachmentServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void {}
}
