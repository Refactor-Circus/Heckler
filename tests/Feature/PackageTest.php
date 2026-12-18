<?php

declare(strict_types=1);

use RefactorCircus\Heckler\Heckler;

it('boots with its service provider', function (): void {
    expect(app(Heckler::class))->toBe(app(Heckler::class));
});
