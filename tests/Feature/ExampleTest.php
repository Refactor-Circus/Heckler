<?php

declare(strict_types=1);

use RefactorCircus\Heckler\Heckler;

it('resolves the singleton', function () {
    expect(app(Heckler::class))->toBeInstanceOf(Heckler::class);
});

it('returns the same instance from the container', function () {
    expect(app(Heckler::class))->toBe(app(Heckler::class));
});

it('merges the package config', function () {
    expect(config('heckler.placeholder'))->toBe('default');
});

it('loads the package views', function () {
    expect(view()->exists('heckler::placeholder'))->toBeTrue();
});

it('registers the artisan command', function () {
    $this->artisan('heckler:placeholder')
        ->expectsOutputToContain('Heckler placeholder command executed.')
        ->assertSuccessful();
});
