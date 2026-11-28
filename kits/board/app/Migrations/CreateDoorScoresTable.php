<?php

declare(strict_types=1);

namespace App\Migrations;

use Tempest\Database\MigratesUp;
use Tempest\Database\QueryStatement;
use Tempest\Database\QueryStatements\CreateTableStatement;

final class CreateDoorScoresTable implements MigratesUp
{
    public string $name = '2026-11-28_000012_create_door_scores_table';

    public function up(): QueryStatement
    {
        return new CreateTableStatement('door_scores')
            ->primary()
            ->string('door', 32)
            ->integer('userId', nullable: true)
            ->string('handle', 24)
            ->integer('score')
            ->json('meta', default: '[]')
            ->datetime('createdAt')
            ->index('door', 'score');
    }
}
