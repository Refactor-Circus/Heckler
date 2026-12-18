<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Support;

use RefactorCircus\Keystone\Database\Tables as KeystoneTables;

/**
 * The table each of Heckler's records lives in, from the `heckler.tables`
 * config key, on the `heckler.database.connection` connection. Models and
 * the migration ask here, so renaming a table is one config change made
 * before the migrations run.
 */
final class Tables extends KeystoneTables
{
    protected const string CONFIG = 'heckler.tables';

    /**
     * @var array<string, string>
     */
    public const array DEFAULTS = [
        'reports' => 'heckler_reports',
        'attachments' => 'heckler_attachments',
    ];
}
