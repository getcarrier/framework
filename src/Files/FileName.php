<?php

declare(strict_types=1);

namespace Carrier\Files;

/** Turns whatever name a caller's browser sent into a safe, short file name. */
final class FileName
{
    public const int MAX = 64;

    /** "../../My Demo!.ZIP" becomes "My_Demo.ZIP"; null when nothing usable is left. */
    public static function sanitize(string $name): ?string
    {
        $base = basename(str_replace('\\', '/', $name));
        $dot = strrpos($base, '.');
        $stem = $dot === false || $dot === 0 ? $base : substr($base, 0, $dot);
        $extension = $dot === false || $dot === 0 ? '' : substr($base, $dot + 1);
        $clean = static fn (string $part): string => trim((string) preg_replace(['/[^A-Za-z0-9._\-]+/', '/_{2,}/'], '_', $part), '._-');
        $stem = $clean($stem);
        $extension = substr((string) preg_replace('/[^A-Za-z0-9]+/', '', $extension), 0, 16);

        if ($stem === '' && $extension === '') {
            return null;
        }

        $stem = $stem !== '' ? $stem : 'file';
        $limit = $extension !== '' ? self::MAX - strlen($extension) - 1 : self::MAX;
        $stem = rtrim(substr($stem, 0, $limit), '._-') ?: 'file';

        return $extension !== '' ? "{$stem}.{$extension}" : $stem;
    }

    /** Lowercase extension without the dot, "" for none. */
    public static function extension(string $name): string
    {
        $dot = strrpos($name, '.');

        return $dot === false || $dot === 0 ? '' : strtolower(substr($name, $dot + 1));
    }

    /** 1536 becomes "1.5K", 3 145 728 becomes "3.0M". */
    public static function size(int $bytes): string
    {
        return match (true) {
            $bytes < 1024 => $bytes . 'B',
            $bytes < 1024 ** 2 => number_format($bytes / 1024, 1) . 'K',
            $bytes < 1024 ** 3 => number_format($bytes / 1024 ** 2, 1) . 'M',
            default => number_format($bytes / 1024 ** 3, 1) . 'G',
        };
    }
}
