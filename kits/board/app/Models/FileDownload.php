<?php

declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;
use Tempest\Database\IsDatabaseModel;

/** A download a caller made: counts toward their daily limits and their ratio. */
final class FileDownload
{
    use IsDatabaseModel;

    public int $userId;

    public int $fileId;

    public int $bytes;

    public DateTimeImmutable $createdAt;

    /** @return array{files: int, bytes: int} since midnight */
    public static function today(int $userId): array
    {
        $since = new DateTimeImmutable('today');
        $rows = self::select()->where('userId = ? AND createdAt >= ?', $userId, $since->format('Y-m-d H:i:s'))->all();

        return ['files' => count($rows), 'bytes' => array_sum(array_map(static fn (self $row) => $row->bytes, $rows))];
    }

    public static function totalBytes(int $userId): int
    {
        return array_sum(array_map(static fn (self $row) => $row->bytes, self::select()->where('userId = ?', $userId)->all()));
    }
}
