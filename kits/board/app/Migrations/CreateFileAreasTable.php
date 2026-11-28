<?php

declare(strict_types=1);

namespace App\Migrations;

use Tempest\Database\MigratesUp;
use Tempest\Database\QueryStatement;
use Tempest\Database\QueryStatements\CreateTableStatement;

final class CreateFileAreasTable implements MigratesUp
{
    public string $name = '2026-11-28_000014_create_file_areas_table';

    public function up(): QueryStatement
    {
        return new CreateTableStatement('file_areas')
            ->primary()
            ->string('key', 24)
            ->string('name', 48)
            ->string('description', nullable: true)
            ->string('store', 32, default: 'local')
            ->string('folder', 128, default: '')
            ->string('acsList', nullable: true)
            ->string('acsDownload', nullable: true)
            ->string('acsUpload', nullable: true)
            ->integer('maxUploadBytes', nullable: true)
            ->string('extensions', nullable: true)
            ->integer('sort', default: 0)
            ->unique('key');
    }
}
