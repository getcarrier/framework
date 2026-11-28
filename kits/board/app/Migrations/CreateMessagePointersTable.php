<?php

declare(strict_types=1);

namespace App\Migrations;

use Tempest\Database\MigratesUp;
use Tempest\Database\QueryStatement;
use Tempest\Database\QueryStatements\CreateTableStatement;

final class CreateMessagePointersTable implements MigratesUp
{
    public string $name = '2026-11-28_000006_create_message_pointers_table';

    public function up(): QueryStatement
    {
        return new CreateTableStatement('message_pointers')
            ->primary()
            ->integer('userId')
            ->integer('areaId')
            ->integer('lastReadId', default: 0)
            ->unique('userId', 'areaId');
    }
}
