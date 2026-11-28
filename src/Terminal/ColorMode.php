<?php

declare(strict_types=1);

namespace Carrier\Terminal;

/**
 * How the sixteen DOS colours are sent to a terminal.
 *
 * The 16-colour modes use the terminal's own palette, which modern colour themes often
 * restyle (dark gray as near-black, for one). The 256-colour and 24-bit modes send the
 * VGA colours themselves, so art looks the same whatever theme the caller runs.
 */
enum ColorMode: string
{
    /** Bright foreground as bold, no bright backgrounds. ANSI.SYS-era terminals. */
    case Bold = 'bold';

    /** Bright foreground as bold, bright backgrounds as blink under CTerm's ESC[?33h. */
    case CTerm = 'cterm';

    /** aixterm bright codes (90-97, 100-107) in the terminal's own palette. */
    case Aixterm = 'aixterm';

    /** The nearest xterm 256-colour entries (16-255, which themes leave alone). */
    case Xterm256 = '256';

    /** Exact VGA colours as 24-bit SGR. */
    case TrueColor = 'rgb';

    /** VGA colour => xterm 256-colour index, in CGA order. */
    public const array XTERM_256 = [16, 19, 34, 37, 124, 127, 130, 248, 240, 63, 83, 87, 203, 207, 227, 231];

    /** VGA palette in CGA order. */
    public const array VGA = [
        [0x00, 0x00, 0x00], [0x00, 0x00, 0xAA], [0x00, 0xAA, 0x00], [0x00, 0xAA, 0xAA],
        [0xAA, 0x00, 0x00], [0xAA, 0x00, 0xAA], [0xAA, 0x55, 0x00], [0xAA, 0xAA, 0xAA],
        [0x55, 0x55, 0x55], [0x55, 0x55, 0xFF], [0x55, 0xFF, 0x55], [0x55, 0xFF, 0xFF],
        [0xFF, 0x55, 0x55], [0xFF, 0x55, 0xFF], [0xFF, 0xFF, 0x55], [0xFF, 0xFF, 0xFF],
    ];

    public function label(): string
    {
        return match ($this) {
            self::Bold => '16-colour bold',
            self::CTerm => 'CTerm',
            self::Aixterm => 'Terminal theme',
            self::Xterm256 => 'VGA 256-colour',
            self::TrueColor => 'VGA 24-bit',
        };
    }

    /**
     * Guess from the terminal type (TTYPE, SSH pty-req, rlogin) and COLORTERM.
     * CTerm and the web client are handled by the caller, which knows more.
     */
    public static function detect(string $type, ?string $colorTerm = null): self
    {
        $type = strtolower($type);

        return match (true) {
            in_array(strtolower((string) $colorTerm), ['truecolor', '24bit'], true) => self::TrueColor,
            (bool) preg_match('/direct|truecolor|24bit|ghostty|kitty|wezterm|alacritty|foot|iterm|contour|rio/', $type) => self::TrueColor,
            str_contains($type, '256col') => self::Xterm256,
            default => self::Aixterm,
        };
    }
}
