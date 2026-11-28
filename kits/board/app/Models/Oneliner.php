<?php

declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;
use Tempest\Database\IsDatabaseModel;

final class Oneliner
{
    use IsDatabaseModel;

    public ?int $userId = null;

    public string $handle;

    public string $text;

    public DateTimeImmutable $createdAt;
}
