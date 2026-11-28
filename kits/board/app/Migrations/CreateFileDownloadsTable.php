<?php

declare(strict_types=1);

namespace App\Migrations;

use Tempest\Database\MigratesUp;
use Tempest\Database\QueryStatement;
use Tempest\Database\QueryStatements\CreateTableStatement;

final class CreateFileDownloadsTable implements MigratesUp
{
    public string $name = '2026-11-28_000016_create_file_downloads_table';

    public function up(): QueryStatement
    {
        return new CreateTableStatement('file_downloads')
            ->primary()
            ->integer('userId')
            ->integer('fileId')
            ->integer('bytes')
            ->datetime('createdAt')
            ->index('userId', 'createdAt');
    }
}
