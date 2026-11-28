<?php

declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;
use Tempest\Database\IsDatabaseModel;

/** One call: who, which node, how they connected, and what they did (P posted, M mailed, D door, O oneliner, V voted, C chat). */
final class Caller
{
    use IsDatabaseModel;

    public int $userId;

    public int $node;

    public string $protocol;

    public ?string $address = null;

    public ?string $terminal = null;

    public string $actions = '';

    public DateTimeImmutable $loggedInAt;

    public ?DateTimeImmutable $loggedOutAt = null;
}
