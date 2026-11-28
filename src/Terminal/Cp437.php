<?php

declare(strict_types=1);

namespace Carrier\Terminal;

/**
 * Code page 437 <-> Unicode.
 *
 * 0x80-0xFF follow unicode.org MAPPINGS/VENDORS/MICSFT/PC/CP437.TXT; the glyphs for
 * 0x01-0x1F and 0x7F follow IBMGRAPH.TXT, which is how BBS terminals draw those bytes.
 */
final class Cp437
{
    private const string LOW = ' ☺☻♥♦♣♠•◘○◙♂♀♪♫☼►◄↕‼¶§▬↨↑↓→←∟↔▲▼';

    private const string HIGH = "ÇüéâäàåçêëèïîìÄÅÉæÆôöòûùÿÖÜ¢£¥₧ƒáíóúñÑªº¿⌐¬½¼¡«»░▒▓│┤╡╢╖╕╣║╗╝╜╛┐└┴┬├─┼╞╟╚╔╩╦╠═╬╧╨╤╥╙╘╒╓╫╪┘┌█▄▌▐▀αßΓπΣσµτΦΘΩδ∞φε∩≡±≥≤⌠⌡÷≈°∙·√ⁿ²■\u{00A0}";

    /** Bytes a terminal acts on rather than draws. They never encode from a glyph. */
    private const array CONTROLS = [0x00, 0x07, 0x08, 0x09, 0x0A, 0x0D, 0x1B];

    /** @var array<int, string>|null */
    private static ?array $toUnicode = null;

    /** @var array<string, string>|null */
    private static ?array $fromUnicode = null;

    /** @return array<int, string> byte => UTF-8 glyph */
    public static function table(): array
    {
        if (self::$toUnicode !== null) {
            return self::$toUnicode;
        }

        $table = [];

        foreach (mb_str_split(self::LOW) as $i => $glyph) {
            $table[$i] = $glyph;
        }

        for ($i = 0x20; $i < 0x7F; $i++) {
            $table[$i] = chr($i);
        }

        $table[0x7F] = '⌂';

        foreach (mb_str_split(self::HIGH) as $i => $glyph) {
            $table[0x80 + $i] = $glyph;
        }

        return self::$toUnicode = $table;
    }

    /** Decode a single byte to its glyph. */
    public static function glyph(int $byte): string
    {
        return self::table()[$byte & 0xFF];
    }

    /**
     * Decode CP437 bytes to UTF-8.
     *
     * With $glyphs, control bytes other than the ones in $keep are decoded to their glyphs
     * (what art editors meant); otherwise they pass through untouched.
     *
     * @param list<int> $keep
     */
    public static function decode(string $bytes, bool $glyphs = false, array $keep = [0x09, 0x0A, 0x0D, 0x1A, 0x1B]): string
    {
        $table = self::table();
        $out = '';
        $length = strlen($bytes);

        for ($i = 0; $i < $length; $i++) {
            $byte = ord($bytes[$i]);

            if ($byte < 0x20) {
                $out .= ($glyphs && ! in_array($byte, $keep, true)) ? $table[$byte] : $bytes[$i];
            } elseif ($byte < 0x80) {
                $out .= $byte === 0x7F && $glyphs ? '⌂' : $bytes[$i];
            } else {
                $out .= $table[$byte];
            }
        }

        return $out;
    }

    /** Encode UTF-8 text to CP437. Characters with no CP437 form are transliterated or become '?'. */
    public static function encode(string $text): string
    {
        if (! preg_match('/[\x80-\xFF]/', $text)) {
            return $text;
        }

        $map = self::reverse();
        $out = '';

        foreach (mb_str_split($text) as $char) {
            if (strlen($char) === 1) {
                $out .= $char;
            } elseif (isset($map[$char])) {
                $out .= $map[$char];
            } else {
                $out .= self::transliterate($char);
            }
        }

        return $out;
    }

    /** @return array<string, string> */
    private static function reverse(): array
    {
        if (self::$fromUnicode !== null) {
            return self::$fromUnicode;
        }

        $map = [];

        foreach (self::table() as $byte => $glyph) {
            if (strlen($glyph) > 1 && ! in_array($byte, self::CONTROLS, true)) {
                $map[$glyph] = chr($byte);
            }
        }

        // Common look-alikes so modern text survives on a CP437 terminal.
        $map += [
            '’' => "'", '‘' => "'", '“' => '"', '”' => '"', '–' => '-', '—' => '-', '…' => '...',
            '✓' => chr(0xFB), '•' => chr(0xF9), '→' => '>', '←' => '<', '×' => 'x', 'ø' => chr(0xED),
            'Ø' => chr(0xED), 'å' => chr(0x86), 'Å' => chr(0x8F), 'æ' => chr(0x91), 'Æ' => chr(0x92),
            '€' => 'E', '©' => '(c)', '®' => '(R)', '™' => 'TM', '⌐' => chr(0xA9), '▪' => chr(0xFE),
            '│' => chr(0xB3), '\u{2060}' => '',
        ];

        return self::$fromUnicode = $map;
    }

    private static function transliterate(string $char): string
    {
        static $cache = [];

        if (isset($cache[$char])) {
            return $cache[$char];
        }

        $ascii = function_exists('transliterator_transliterate')
            ? (string) transliterator_transliterate('Any-Latin; Latin-ASCII; [:^ASCII:] Remove', $char)
            : '';

        return $cache[$char] = ($ascii === '' || ! ctype_print($ascii)) ? '?' : $ascii;
    }
}
