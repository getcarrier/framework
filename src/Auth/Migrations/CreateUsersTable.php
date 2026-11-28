<?php

declare(strict_types=1);

namespace Carrier\Auth\Migrations;

use Tempest\Database\MigratesUp;
use Tempest\Database\QueryStatement;
use Tempest\Database\QueryStatements\CreateTableStatement;

final class CreateUsersTable implements MigratesUp
{
    public string $name = '2026-11-28_000001_create_users_table';

    public function up(): QueryStatement
    {
        return new CreateTableStatement('users')
            ->primary()
            ->string('handle', 24)
            ->string('password')
            ->string('realName', 48, nullable: true)
            ->string('location', 48, nullable: true)
            ->string('email', 96, nullable: true)
            ->integer('securityLevel', default: 20)
            ->string('flags', 26, default: '')
            ->json('groups', default: '[]')
            ->integer('calls', default: 0)
            ->integer('posts', default: 0)
            ->integer('minutesToday', default: 0)
            ->string('minutesDate', 10, nullable: true)
            ->json('settings', default: '{}')
            ->datetime('lastLoginAt', nullable: true)
            ->datetime('createdAt', nullable: true)
            ->unique('handle');
    }
}
