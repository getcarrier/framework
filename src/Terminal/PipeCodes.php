<?php

declare(strict_types=1);

namespace Carrier\Terminal;

/**
 * Renders Mystic/Renegade-style pipe codes and MCI display codes to ANSI.
 *
 *   |00-|15 foreground, |16-|23 background, |24-|31 bright (iCE) background
 *   |CL clear  |CR newline  |BE bell  |PA pause  |PN wait key  |PE wait Enter  |DE delay
 *   |[X## column  |[Y## row  |[A##/B/C/D move  |[K clear to EOL  |[0 hide / |[1 show cursor
 *   |SA/|RA save/restore attribute   |SS/|RS save/restore cursor   || or |PI literal pipe
 *   |$R## |$L## |$C## pad the next MCI code right/left/centre   |$D##c repeat c ## times
 *   |XY or %XY  MCI display code (|UN handle, |BN BBS name ...) resolved by a callback
 */
final class PipeCodes
{
    private const string PATTERN = '/\|(\d\d)|\|\|'
        . '|\|\[([XYABCD])(\d\d)|\|\[([K01])'
        . '|\|\$([RLC])(\d\d)|\|\$D(\d\d)(.)'
        . '|([|%])([A-Z][A-Z0-9])/u';

    /**
     * Render to a list of output strings and actions.
     *
     * @param (\Closure(string): ?string)|null $mci resolves a two-letter code to text, or null if unknown
     * @return list<string|PipeAction>
     */
    public static function render(string $text, Attr $attr, ?\Closure $mci = null, ColorMode $colors = ColorMode::Aixterm): array
    {
        if (! str_contains($text, '|') && ! str_contains($text, '%')) {
            return [$text];
        }

        $out = [];
        $buffer = '';
        $savedAttr = null;
        $pad = null;
        $offset = 0;

        preg_match_all(self::PATTERN, $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL);

        foreach ($matches as $m) {
            [$whole, $position] = $m[0];
            $buffer .= substr($text, $offset, $position - $offset);
            $offset = $position + strlen($whole);

            if ($m[1][0] !== null) {
                $code = (int) $m[1][0];

                if ($code > 31) {
                    $buffer .= $whole;
                    continue;
                }

                if ($code < 16) {
                    $attr->fg = $code;
                } else {
                    $attr->bg = $code - 16;
                }

                $buffer .= $attr->sgr($colors);
                continue;
            }

            if ($whole === '||') {
                $buffer .= '|';
                continue;
            }

            if ($m[2][0] !== null) {
                $n = (int) $m[3][0];
                $buffer .= match ($m[2][0]) {
                    'X' => Ansi::column($n),
                    'Y' => "\e[{$n}d",
                    'A' => Ansi::up($n),
                    'B' => Ansi::down($n),
                    'C' => Ansi::right($n),
                    'D' => Ansi::left($n),
                };
                continue;
            }

            if ($m[4][0] !== null) {
                $buffer .= match ($m[4][0]) {
                    'K' => Ansi::CLEAR_EOL,
                    '0' => Ansi::HIDE_CURSOR,
                    '1' => Ansi::SHOW_CURSOR,
                };
                continue;
            }

            if ($m[5][0] !== null) {
                $pad = [$m[5][0], (int) $m[6][0]];
                continue;
            }

            if ($m[7][0] !== null) {
                $buffer .= str_repeat($m[8][0], (int) $m[7][0]);
                continue;
            }

            $sigil = $m[9][0];
            $code = $m[10][0];

            if ($sigil === '|') {
                $handled = true;

                switch ($code) {
                    case 'CL':
                        $buffer .= Ansi::CLEAR;
                        break;
                    case 'CR':
                        $buffer .= "\r\n";
                        break;
                    case 'BE':
                        $buffer .= "\x07";
                        break;
                    case 'PI':
                        $buffer .= '|';
                        break;
                    case 'SA':
                        $savedAttr = $attr->copy();
                        break;
                    case 'RA':
                        if ($savedAttr !== null) {
                            [$attr->fg, $attr->bg, $attr->blink] = [$savedAttr->fg, $savedAttr->bg, $savedAttr->blink];
                            $buffer .= $attr->sgr($colors);
                        }
                        break;
                    case 'SS':
                        $buffer .= Ansi::SAVE;
                        break;
                    case 'RS':
                        $buffer .= Ansi::RESTORE;
                        break;
                    case 'PA':
                    case 'PN':
                    case 'PE':
                    case 'DE':
                        if ($buffer !== '') {
                            $out[] = $buffer;
                            $buffer = '';
                        }
                        $out[] = PipeAction::from($code);
                        break;
                    default:
                        $handled = false;
                }

                if ($handled) {
                    continue;
                }
            }

            $value = $mci !== null ? $mci($code) : null;

            if ($value === null) {
                $buffer .= $whole;
                continue;
            }

            if ($pad !== null) {
                $value = self::pad($value, $pad[0], $pad[1]);
                $pad = null;
            }

            $buffer .= $value;
        }

        $buffer .= substr($text, $offset);

        if ($buffer !== '') {
            $out[] = $buffer;
        }

        return $out;
    }

    /** Remove pipe colour and control codes, leaving MCI codes untouched. */
    public static function strip(string $text): string
    {
        return (string) preg_replace('/\|(\d\d|CL|CR|BE|PA|PN|PE|DE|SA|RA|SS|RS|\[[XYABCD]\d\d|\[[K01]|\$[RLC]\d\d)/', '', str_replace('||', "\0", $text))
            |> (static fn (string $s): string => str_replace("\0", '|', $s));
    }

    /** Make user-supplied text safe to embed in a pipe-coded string. */
    public static function escape(string $text): string
    {
        return str_replace(['|', "\e"], ['||', ''], $text);
    }

    /** Printable width of pipe-coded text. */
    public static function length(string $text): int
    {
        return mb_strwidth(Ansi::strip(self::strip($text)));
    }

    public static function pad(string $value, string $mode, int $width): string
    {
        $len = mb_strwidth($value);

        if ($len >= $width) {
            return mb_strimwidth($value, 0, $width);
        }

        return match ($mode) {
            'R' => $value . str_repeat(' ', $width - $len),
            'L' => str_repeat(' ', $width - $len) . $value,
            default => str_repeat(' ', intdiv($width - $len, 2)) . $value . str_repeat(' ', $width - $len - intdiv($width - $len, 2)),
        };
    }
}
