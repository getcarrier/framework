<?php

declare(strict_types=1);

namespace App\Migrations;

use Tempest\Database\MigratesUp;
use Tempest\Database\QueryStatement;
use Tempest\Database\QueryStatements\CreateTableStatement;

final class CreateOnelinersTable implements MigratesUp
{
    public string $name = '2026-11-28_000008_create_oneliners_table';

    public function up(): QueryStatement
    {
        return new CreateTableStatement('oneliners')
            ->primary()
            ->integer('userId', nullable: true)
            ->string('handle', 24)
            ->string('text', 80)
            ->datetime('createdAt');
    }
}
