<?php

declare(strict_types=1);

namespace App\Migrations;

use Tempest\Database\MigratesUp;
use Tempest\Database\QueryStatement;
use Tempest\Database\QueryStatements\CreateTableStatement;

final class CreateMessageAreasTable implements MigratesUp
{
    public string $name = '2026-11-28_000004_create_message_areas_table';

    public function up(): QueryStatement
    {
        return new CreateTableStatement('message_areas')
            ->primary()
            ->integer('conferenceId')
            ->string('key', 24)
            ->string('name', 48)
            ->string('description', nullable: true)
            ->string('acsRead', nullable: true)
            ->string('acsWrite', nullable: true)
            ->boolean('anonymous', default: false)
            ->integer('sort', default: 0)
            ->unique('key');
    }
}
