<?php

declare(strict_types=1);

namespace App\Migrations;

use Tempest\Database\MigratesUp;
use Tempest\Database\QueryStatement;
use Tempest\Database\QueryStatements\CreateTableStatement;

final class CreateFileEntriesTable implements MigratesUp
{
    public string $name = '2026-11-28_000015_create_file_entries_table';

    public function up(): QueryStatement
    {
        return new CreateTableStatement('file_entries')
            ->primary()
            ->integer('areaId')
            ->string('name', 64)
            ->integer('size')
            ->string('sha256', 64)
            ->text('description', nullable: true)
            ->integer('uploaderId', nullable: true)
            ->string('uploaderHandle', 24, default: '')
            ->boolean('approved', default: true)
            ->integer('downloads', default: 0)
            ->datetime('createdAt')
            ->datetime('lastDownloadAt', nullable: true)
            ->unique('areaId', 'name');
    }
}
