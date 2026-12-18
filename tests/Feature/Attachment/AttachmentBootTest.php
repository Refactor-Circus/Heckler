<?php

declare(strict_types=1);

use RefactorCircus\Heckler\Domains\Attachment\AttachmentServiceProvider;
use RefactorCircus\Heckler\Domains\Attachment\Exceptions\ImageSupportMissingException;
use RefactorCircus\Heckler\Domains\Attachment\Support\ImageSanitiser;

/*
 * Criterion 74: attachments on with metadata stripping and no ext-gd fail
 * at boot. GD is asked of the bound ImageSanitiser, the seam these tests
 * use.
 */

uses(RebootsWithConfig::class);

function bootAttachments(bool $gd): void
{
    app()->instance(ImageSanitiser::class, new ImageSanitiser(gdAvailable: $gd));

    (new AttachmentServiceProvider(app()))->boot();
}

it('fails at boot when stripping is on and GD is missing', function (): void {
    config(['heckler.attachments.enabled' => true, 'heckler.attachments.strip_metadata' => true]);

    bootAttachments(gd: false);
})->throws(ImageSupportMissingException::class, 'ext-gd');

it('boots without GD when attachments or stripping are off', function (array $config): void {
    config($config);

    bootAttachments(gd: false);

    expect(true)->toBeTrue();
})->with([
    'attachments off' => [['heckler.attachments.enabled' => false, 'heckler.attachments.strip_metadata' => true]],
    'stripping off' => [['heckler.attachments.enabled' => true, 'heckler.attachments.strip_metadata' => false]],
]);

it('boots with attachments and stripping on when GD is there', function (): void {
    $this->rebootWith(['heckler.attachments.enabled' => true, 'heckler.attachments.strip_metadata' => true]);

    expect(app(ImageSanitiser::class)->isSupported())->toBe(extension_loaded('gd'))
        ->and(config('heckler.attachments.enabled'))->toBeTrue();
});
