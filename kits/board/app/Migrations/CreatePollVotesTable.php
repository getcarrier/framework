<?php

declare(strict_types=1);

namespace App\Migrations;

use Tempest\Database\MigratesUp;
use Tempest\Database\QueryStatement;
use Tempest\Database\QueryStatements\CreateTableStatement;

final class CreatePollVotesTable implements MigratesUp
{
    public string $name = '2026-11-28_000011_create_poll_votes_table';

    public function up(): QueryStatement
    {
        return new CreateTableStatement('poll_votes')
            ->primary()
            ->integer('pollId')
            ->integer('pollOptionId')
            ->integer('userId')
            ->datetime('createdAt')
            ->unique('pollId', 'userId');
    }
}
