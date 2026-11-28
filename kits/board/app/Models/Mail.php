<?php

declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;
use Tempest\Database\IsDatabaseModel;
use Tempest\Database\Table;

/** Private user-to-user mail. */
#[Table('mail')]
final class Mail
{
    use IsDatabaseModel;

    public ?int $fromUserId = null;

    public int $toUserId;

    public ?int $replyToId = null;

    public string $fromName;

    public string $subject;

    public string $body;

    public ?DateTimeImmutable $readAt = null;

    public bool $deletedBySender = false;

    public bool $deletedByRecipient = false;

    public DateTimeImmutable $createdAt;

    public static function unreadFor(int $userId): int
    {
        return self::count()->where('toUserId = ? AND readAt IS NULL AND deletedByRecipient = ?', $userId, false)->execute();
    }

    /** @return list<self> */
    public static function inbox(int $userId): array
    {
        return self::select()->where('toUserId = ? AND deletedByRecipient = ?', $userId, false)->orderBy('id', \Tempest\Database\Direction::DESC)->all();
    }
}
