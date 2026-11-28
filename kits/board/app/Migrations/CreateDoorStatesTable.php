<?php

declare(strict_types=1);

namespace App\Migrations;

use Tempest\Database\MigratesUp;
use Tempest\Database\QueryStatement;
use Tempest\Database\QueryStatements\CreateTableStatement;

final class CreateDoorStatesTable implements MigratesUp
{
    public string $name = '2026-11-28_000013_create_door_states_table';

    public function up(): QueryStatement
    {
        return new CreateTableStatement('door_states')
            ->primary()
            ->string('door', 32)
            ->integer('userId')
            ->json('state', default: '{}')
            ->datetime('updatedAt')
            ->unique('door', 'userId');
    }
}
