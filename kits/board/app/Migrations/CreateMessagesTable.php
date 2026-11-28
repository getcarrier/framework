<?php

declare(strict_types=1);

namespace App\Migrations;

use Tempest\Database\MigratesUp;
use Tempest\Database\QueryStatement;
use Tempest\Database\QueryStatements\CreateTableStatement;

final class CreateMessagesTable implements MigratesUp
{
    public string $name = '2026-11-28_000005_create_messages_table';

    public function up(): QueryStatement
    {
        return new CreateTableStatement('messages')
            ->primary()
            ->integer('areaId')
            ->integer('replyToId', nullable: true)
            ->integer('userId', nullable: true)
            ->string('fromName', 48)
            ->string('toName', 48, default: 'All')
            ->string('subject', 72)
            ->text('body')
            ->datetime('createdAt')
            ->index('areaId', 'id');
    }
}
