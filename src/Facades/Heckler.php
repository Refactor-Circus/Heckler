<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @see \RefactorCircus\Heckler\Heckler
 */
class Heckler extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \RefactorCircus\Heckler\Heckler::class;
    }
}
