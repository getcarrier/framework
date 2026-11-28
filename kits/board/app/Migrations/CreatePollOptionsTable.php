<?php

declare(strict_types=1);

namespace App\Migrations;

use Tempest\Database\MigratesUp;
use Tempest\Database\QueryStatement;
use Tempest\Database\QueryStatements\CreateTableStatement;

final class CreatePollOptionsTable implements MigratesUp
{
    public string $name = '2026-11-28_000010_create_poll_options_table';

    public function up(): QueryStatement
    {
        return new CreateTableStatement('poll_options')
            ->primary()
            ->integer('pollId')
            ->string('text', 72)
            ->index('pollId');
    }
}
