<?php

declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;
use Tempest\Database\IsDatabaseModel;

final class Message
{
    use IsDatabaseModel;

    public int $areaId;

    public ?int $replyToId = null;

    public ?int $userId = null;

    public string $fromName;

    public string $toName = 'All';

    public string $subject;

    public string $body;

    public DateTimeImmutable $createdAt;
}
