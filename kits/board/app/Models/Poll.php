<?php

declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;
use Tempest\Database\IsDatabaseModel;

final class Poll
{
    use IsDatabaseModel;

    public ?int $userId = null;

    public string $question;

    public bool $allowNewOptions = true;

    public ?DateTimeImmutable $closesAt = null;

    public DateTimeImmutable $createdAt;

    public function isOpen(): bool
    {
        return $this->closesAt === null || $this->closesAt > new DateTimeImmutable();
    }
}
