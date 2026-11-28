<?php

declare(strict_types=1);

namespace App\Models;

use Tempest\Database\IsDatabaseModel;

/** How far a user has read in an area. */
final class MessagePointer
{
    use IsDatabaseModel;

    public int $userId;

    public int $areaId;

    public int $lastReadId = 0;

    public static function lastRead(int $userId, int $areaId): int
    {
        return self::select()->where('userId = ? AND areaId = ?', $userId, $areaId)->first()?->lastReadId ?? 0;
    }

    public static function mark(int $userId, int $areaId, int $messageId): void
    {
        $pointer = self::select()->where('userId = ? AND areaId = ?', $userId, $areaId)->first();

        if ($pointer === null) {
            self::create(userId: $userId, areaId: $areaId, lastReadId: $messageId);
        } elseif ($messageId > $pointer->lastReadId) {
            $pointer->lastReadId = $messageId;
            $pointer->save();
        }
    }
}
