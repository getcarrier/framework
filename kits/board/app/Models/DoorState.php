<?php

declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;
use Tempest\Database\IsDatabaseModel;

/** Saved game state for a door, one row per user per door. */
final class DoorState
{
    use IsDatabaseModel;

    public string $door;

    public int $userId;

    /** @var array<string, mixed> */
    public array $state = [];

    public DateTimeImmutable $updatedAt;

    public static function fetch(string $door, int $userId): ?array
    {
        return self::select()->where('door = ? AND userId = ?', $door, $userId)->first()?->state;
    }

    public static function put(string $door, int $userId, array $state): void
    {
        $row = self::select()->where('door = ? AND userId = ?', $door, $userId)->first() ?? new self();
        $row->door = $door;
        $row->userId = $userId;
        $row->state = $state;
        $row->updatedAt = new DateTimeImmutable();
        $row->save();
    }
}
