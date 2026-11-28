<?php

declare(strict_types=1);

namespace Carrier\Art;

use Carrier\Terminal\Attr;
use Carrier\Terminal\ColorMode;

/**
 * Turns a {@see Canvas} back into terminal output, or into HTML for the web.
 */
final class CanvasRenderer
{
    /** VGA palette in CGA order. */
    public const array PALETTE = [
        '#000000', '#0000aa', '#00aa00', '#00aaaa', '#aa0000', '#aa00aa', '#aa5500', '#aaaaaa',
        '#555555', '#5555ff', '#55ff55', '#55ffff', '#ff5555', '#ff55ff', '#ffff55', '#ffffff',
    ];

    /**
     * Terminal lines for rows [$from, $to). Each line is cropped to $cols and starts at column 1.
     *
     * @return list<string>
     */
    public static function lines(Canvas $canvas, int $cols, ColorMode $colors = ColorMode::Aixterm, int $from = 0, ?int $to = null): array
    {
        $to ??= $canvas->height();
        $width = min($canvas->width, $cols);
        $lines = [];

        for ($y = $from; $y < $to; $y++) {
            $length = min($width, $canvas->rowLength($y));
            $line = '';
            $current = Canvas::DEFAULT_ATTR; // every line starts after a reset

            for ($x = 0; $x < $length; $x++) {
                $attr = $canvas->attrs[$y][$x] ?? Canvas::DEFAULT_ATTR;

                if ($attr !== $current) {
                    $line .= Attr::fromPacked($attr)->sgr($colors);
                    $current = $attr;
                }

                $line .= $canvas->chars[$y][$x] ?? ' ';
            }

            $lines[] = $current === Canvas::DEFAULT_ATTR ? $line : $line . "\e[0m";
        }

        return $lines;
    }

    /**
     * Rows joined with CRLF, wrapped in autowrap-off/on so full-width rows never double-space,
     * whether the terminal wraps immediately (CTerm) or deferred (xterm).
     */
    public static function ansi(Canvas $canvas, int $cols, ColorMode $colors = ColorMode::Aixterm, int $from = 0, ?int $to = null): string
    {
        return "\e[?7l" . implode("\r\n", self::lines($canvas, $cols, $colors, $from, $to)) . "\e[0m\e[?7h";
    }

    public static function html(Canvas $canvas, string $class = 'ansi'): string
    {
        $html = '<pre class="' . htmlspecialchars($class) . '">';
        $height = $canvas->height();

        for ($y = 0; $y < $height; $y++) {
            $length = $canvas->rowLength($y);
            $current = -1;
            $run = '';

            for ($x = 0; $x < $length; $x++) {
                $attr = $canvas->attrs[$y][$x] ?? Canvas::DEFAULT_ATTR;

                if ($attr !== $current) {
                    $html .= self::span($run, $current);
                    $run = '';
                    $current = $attr;
                }

                $run .= $canvas->chars[$y][$x] ?? ' ';
            }

            $html .= self::span($run, $current) . "\n";
        }

        return $html . '</pre>';
    }

    private static function span(string $text, int $attr): string
    {
        if ($text === '') {
            return '';
        }

        $a = Attr::fromPacked($attr);
        $style = 'color:' . self::PALETTE[$a->fg];

        if ($a->bg !== 0) {
            $style .= ';background:' . self::PALETTE[$a->bg];
        }

        return '<span style="' . $style . '"' . ($a->blink ? ' class="blink"' : '') . '>' . htmlspecialchars($text) . '</span>';
    }
}
