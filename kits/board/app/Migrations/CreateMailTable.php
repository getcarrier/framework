<?php

declare(strict_types=1);

namespace App\Migrations;

use Tempest\Database\MigratesUp;
use Tempest\Database\QueryStatement;
use Tempest\Database\QueryStatements\CreateTableStatement;

final class CreateMailTable implements MigratesUp
{
    public string $name = '2026-11-28_000007_create_mail_table';

    public function up(): QueryStatement
    {
        return new CreateTableStatement('mail')
            ->primary()
            ->integer('fromUserId', nullable: true)
            ->integer('toUserId')
            ->integer('replyToId', nullable: true)
            ->string('fromName', 48)
            ->string('subject', 72)
            ->text('body')
            ->datetime('readAt', nullable: true)
            ->boolean('deletedBySender', default: false)
            ->boolean('deletedByRecipient', default: false)
            ->datetime('createdAt')
            ->index('toUserId', 'readAt');
    }
}
