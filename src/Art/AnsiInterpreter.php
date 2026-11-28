<?php

declare(strict_types=1);

namespace Carrier\Art;

use Carrier\Terminal\Attr;

/**
 * Plays ANSI art (as UTF-8 text) onto a {@see Canvas}, like a terminal would.
 *
 * Two wrap rules. Immediate (ANSI.SYS, CTerm/SyncTERM, ansilove): writing the last column
 * moves the cursor to the next line at once, so .ans art leaves the CRLF off full rows and a
 * CRLF after a full row means a blank line. Deferred (xterm): the cursor waits in the last
 * column, so a full row followed by CRLF is just one row; used for UTF-8 text files, which
 * are written line by line. Pipe colour codes are understood too.
 */
final class AnsiInterpreter
{
    private const int MAX_ROWS = 2000;

    public static function render(string $text, int $width = 80, bool $pipes = true, bool $iceColors = false, bool $immediateWrap = false): Canvas
    {
        $canvas = new Canvas($width);
        $attr = new Attr();
        $x = 0;
        $y = 0;
        $saved = [0, 0];
        $pendingWrap = false;

        $pattern = $pipes
            ? '/\e\[([0-9;?=<> ]*)([@-~])|\e.|\|(\d\d)|\|(CL|CR|PA|BE)|./su'
            : '/\e\[([0-9;?=<> ]*)([@-~])|\e.|./su';

        preg_match_all($pattern, $text, $tokens, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);

        foreach ($tokens as $token) {
            $whole = $token[0];

            if (isset($token[2])) {
                $params = array_map(intval(...), $token[1] === '' ? [] : explode(';', ltrim($token[1], '?=<> ')));
                $p1 = $params[0] ?? 0;
                $p2 = $params[1] ?? 0;
                $pendingWrap = false;

                switch ($token[2]) {
                    case 'm':
                        if (! str_starts_with($token[1], '?') && ! str_starts_with($token[1], '=')) {
                            $attr->applySgr($params);
                        }
                        break;
                    case 'H':
                    case 'f':
                        $y = max(1, $p1) - 1;
                        $x = min($width - 1, max(1, $p2) - 1);
                        break;
                    case 'A':
                        $y = max(0, $y - max(1, $p1));
                        break;
                    case 'B':
                        $y += max(1, $p1);
                        break;
                    case 'C':
                        $x = min($width - 1, $x + max(1, $p1));
                        break;
                    case 'D':
                        $x = max(0, $x - max(1, $p1));
                        break;
                    case 'G':
                        $x = min($width - 1, max(1, $p1) - 1);
                        break;
                    case 'd':
                        $y = max(1, $p1) - 1;
                        break;
                    case 'J':
                        if ($p1 === 2) {
                            $canvas->clear();
                            $x = $y = 0;
                        }
                        break;
                    case 'K':
                        $canvas->clearLine($y, $p1 === 0 ? $x : 0, $attr->pack());
                        break;
                    case 's':
                        $saved = [$x, $y];
                        break;
                    case 'u':
                        [$x, $y] = $saved;
                        break;
                }

                continue;
            }

            if (isset($token[3])) {
                $code = (int) $token[3];

                if ($code < 16) {
                    $attr->fg = $code;
                } elseif ($code < 32) {
                    $attr->bg = $code - 16;
                } else {
                    self::printChar($canvas, $x, $y, $pendingWrap, $width, '|', $attr, $iceColors, $immediateWrap);
                    foreach (str_split($token[3]) as $digit) {
                        self::printChar($canvas, $x, $y, $pendingWrap, $width, $digit, $attr, $iceColors, $immediateWrap);
                    }
                }

                continue;
            }

            if (isset($token[4])) {
                match ($token[4]) {
                    'CL' => [$canvas->clear(), $x = $y = 0],
                    'CR' => [$x = 0, $y++],
                    default => null, // pauses and bells have no effect on the picture
                };
                $pendingWrap = false;

                continue;
            }

            if ($whole[0] === "\e") {
                continue; // other escape sequences have no effect on the picture
            }

            switch ($whole) {
                case "\x1A":
                    break 2;
                case "\r":
                    $x = 0;
                    $pendingWrap = false;
                    break;
                case "\n":
                    $x = 0;
                    $y++;
                    $pendingWrap = false;
                    break;
                case "\t":
                    $x = min($width - 1, ($x + 8) & ~7);
                    break;
                case "\x08":
                    $x = max(0, $x - 1);
                    $pendingWrap = false;
                    break;
                case "\x07":
                case "\0":
                    break;
                default:
                    self::printChar($canvas, $x, $y, $pendingWrap, $width, $whole, $attr, $iceColors, $immediateWrap);
            }

            if ($y >= self::MAX_ROWS) {
                break;
            }
        }

        return $canvas;
    }

    private static function printChar(Canvas $canvas, int &$x, int &$y, bool &$pendingWrap, int $width, string $char, Attr $attr, bool $iceColors, bool $immediateWrap): void
    {
        if ($pendingWrap) {
            $x = 0;
            $y++;
            $pendingWrap = false;
        }

        $packed = $attr->pack();

        if ($iceColors && $attr->blink) {
            $packed = ($packed & ~0x100) | 0x80; // blink bit means bright background
        }

        $canvas->put($x, $y, $char, $packed);

        if ($x < $width - 1) {
            $x++;
        } elseif ($immediateWrap) {
            $x = 0;
            $y++;
        } else {
            $pendingWrap = true;
        }
    }
}
