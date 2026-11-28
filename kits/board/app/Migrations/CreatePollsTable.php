<?php

declare(strict_types=1);

namespace App\Migrations;

use Tempest\Database\MigratesUp;
use Tempest\Database\QueryStatement;
use Tempest\Database\QueryStatements\CreateTableStatement;

final class CreatePollsTable implements MigratesUp
{
    public string $name = '2026-11-28_000009_create_polls_table';

    public function up(): QueryStatement
    {
        return new CreateTableStatement('polls')
            ->primary()
            ->integer('userId', nullable: true)
            ->string('question', 120)
            ->boolean('allowNewOptions', default: true)
            ->datetime('closesAt', nullable: true)
            ->datetime('createdAt');
    }
}
