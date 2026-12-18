<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Tests;

use Orchestra\Testbench\TestCase as Orchestra;
use RefactorCircus\Heckler\HecklerServiceProvider;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [
            HecklerServiceProvider::class,
        ];
    }
}
