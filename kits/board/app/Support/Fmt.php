<?php

declare(strict_types=1);

namespace App\Support;

use Carrier\Terminal\PipeCodes;
use DateTimeInterface;

/** Small formatting helpers for screens. */
final class Fmt
{
    /** Pad or cut literal text to a width (pipe codes in $text are escaped). */
    public static function cell(?string $text, int $width, string $align = 'R'): string
    {
        return PipeCodes::escape(PipeCodes::pad((string) $text, $align, $width));
    }

    public static function ago(?DateTimeInterface $time): string
    {
        if ($time === null) {
            return 'never';
        }

        $seconds = max(0, time() - $time->getTimestamp());

        return match (true) {
            $seconds < 60 => 'just now',
            $seconds < 3600 => intdiv($seconds, 60) . 'm ago',
            $seconds < 86400 => intdiv($seconds, 3600) . 'h ago',
            $seconds < 86400 * 30 => intdiv($seconds, 86400) . 'd ago',
            default => $time->format('Y-m-d'),
        };
    }

    /** A bar of block characters, e.g. for poll results. */
    public static function bar(float $fraction, int $width, string $color = '|11'): string
    {
        $full = (int) round(max(0, min(1, $fraction)) * $width);

        return $color . str_repeat("\u{2588}", $full) . '|08' . str_repeat("\u{2591}", $width - $full) . '|07';
    }

    public static function rule(int $width = 79, string $color = '|08', string $char = "\u{2500}"): string
    {
        return $color . str_repeat($char, $width) . '|07';
    }
}
