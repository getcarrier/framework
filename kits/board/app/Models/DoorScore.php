<?php

declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;
use Tempest\Database\Direction;
use Tempest\Database\IsDatabaseModel;

final class DoorScore
{
    use IsDatabaseModel;

    public string $door;

    public ?int $userId = null;

    public string $handle;

    public int $score;

    /** @var array<string, mixed> */
    public array $meta = [];

    public DateTimeImmutable $createdAt;

    /** @return list<self> */
    public static function top(string $door, int $limit = 10): array
    {
        return self::select()->where('door = ?', $door)->orderBy('score', Direction::DESC)->orderBy('id')->limit($limit)->all();
    }
}
