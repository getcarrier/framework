<?php

declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;
use Tempest\Database\IsDatabaseModel;

final class PollVote
{
    use IsDatabaseModel;

    public int $pollId;

    public int $pollOptionId;

    public int $userId;

    public DateTimeImmutable $createdAt;
}
