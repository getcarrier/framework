<?php

declare(strict_types=1);

namespace App\Migrations;

use Tempest\Database\MigratesUp;
use Tempest\Database\QueryStatement;
use Tempest\Database\QueryStatements\CreateTableStatement;

final class CreateCallersTable implements MigratesUp
{
    public string $name = '2026-11-28_000002_create_callers_table';

    public function up(): QueryStatement
    {
        return new CreateTableStatement('callers')
            ->primary()
            ->integer('userId')
            ->integer('node')
            ->string('protocol', 16)
            ->string('address', 64, nullable: true)
            ->string('terminal', 64, nullable: true)
            ->string('actions', 16, default: '')
            ->datetime('loggedInAt')
            ->datetime('loggedOutAt', nullable: true)
            ->index('loggedInAt');
    }
}
