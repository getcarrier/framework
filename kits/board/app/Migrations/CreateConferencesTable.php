<?php

declare(strict_types=1);

namespace App\Migrations;

use Tempest\Database\MigratesUp;
use Tempest\Database\QueryStatement;
use Tempest\Database\QueryStatements\CreateTableStatement;

final class CreateConferencesTable implements MigratesUp
{
    public string $name = '2026-11-28_000003_create_conferences_table';

    public function up(): QueryStatement
    {
        return new CreateTableStatement('conferences')
            ->primary()
            ->string('key', 24)
            ->string('name', 48)
            ->string('description', nullable: true)
            ->string('acsRead', nullable: true)
            ->integer('sort', default: 0)
            ->unique('key');
    }
}
