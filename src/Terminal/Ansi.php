<?php

declare(strict_types=1);

namespace Carrier\Terminal;

/**
 * Escape sequence builders. Coordinates are 1-based, column first.
 */
final class Ansi
{
    public const string RESET = "\e[0m";

    public const string CLEAR = "\e[2J\e[H";

    public const string CLEAR_EOL = "\e[K";

    public const string CLEAR_EOS = "\e[J";

    public const string HIDE_CURSOR = "\e[?25l";

    public const string SHOW_CURSOR = "\e[?25h";

    public const string SAVE = "\e[s";

    public const string RESTORE = "\e[u";

    public const string HOME = "\e[H";

    public static function goto(int $col, int $row): string
    {
        return "\e[" . max(1, $row) . ';' . max(1, $col) . 'H';
    }

    public static function column(int $col): string
    {
        return "\e[" . max(1, $col) . 'G';
    }

    public static function up(int $n = 1): string
    {
        return $n > 0 ? "\e[{$n}A" : '';
    }

    public static function down(int $n = 1): string
    {
        return $n > 0 ? "\e[{$n}B" : '';
    }

    public static function right(int $n = 1): string
    {
        return $n > 0 ? "\e[{$n}C" : '';
    }

    public static function left(int $n = 1): string
    {
        return $n > 0 ? "\e[{$n}D" : '';
    }

    public static function scrollRegion(int $top, int $bottom): string
    {
        return "\e[{$top};{$bottom}r";
    }

    public static function resetScrollRegion(): string
    {
        return "\e[r";
    }

    /** Strip escape sequences, leaving printable text. */
    public static function strip(string $text): string
    {
        return (string) preg_replace('/\e(\[[0-9;?=<> ]*[@-~]|[@-Z\\\\-_])/', '', $text);
    }
}
