<?php

declare(strict_types=1);

namespace Carrier\Art;

use Carrier\Terminal\Attr;

/**
 * A grid of character cells, each a glyph plus a packed {@see Attr}.
 */
final class Canvas
{
    public const int DEFAULT_ATTR = 0x07;

    /** @var array<int, array<int, string>> */
    public array $chars = [];

    /** @var array<int, array<int, int>> */
    public array $attrs = [];

    public function __construct(public readonly int $width = 80)
    {
    }

    public function put(int $x, int $y, string $char, int $attr): void
    {
        if ($x < 0 || $x >= $this->width || $y < 0) {
            return;
        }

        $this->chars[$y][$x] = $char;
        $this->attrs[$y][$x] = $attr;
    }

    public function char(int $x, int $y): string
    {
        return $this->chars[$y][$x] ?? ' ';
    }

    public function attr(int $x, int $y): int
    {
        return $this->attrs[$y][$x] ?? self::DEFAULT_ATTR;
    }

    public function height(): int
    {
        return $this->chars === [] ? 0 : max(array_keys($this->chars)) + 1;
    }

    /** Cells used in row $y: up to the last cell that is not a plain blank. */
    public function rowLength(int $y): int
    {
        $row = $this->chars[$y] ?? [];

        if ($row === []) {
            return 0;
        }

        for ($x = max(array_keys($row)); $x >= 0; $x--) {
            $char = $row[$x] ?? ' ';
            $attr = $this->attrs[$y][$x] ?? self::DEFAULT_ATTR;

            if ($char !== ' ' || ($attr & 0xF0) !== 0) {
                return $x + 1;
            }
        }

        return 0;
    }

    /** Plain text of a row segment. */
    public function text(int $y, int $from = 0, ?int $length = null): string
    {
        $length ??= $this->width - $from;
        $out = '';

        for ($x = $from; $x < $from + $length && $x < $this->width; $x++) {
            $out .= $this->chars[$y][$x] ?? ' ';
        }

        return $out;
    }

    public function clear(): void
    {
        $this->chars = [];
        $this->attrs = [];
    }

    public function clearLine(int $y, int $fromX, int $attr): void
    {
        for ($x = $fromX; $x < $this->width; $x++) {
            $this->chars[$y][$x] = ' ';
            $this->attrs[$y][$x] = $attr & 0xF0 | 0x07;
        }
    }

    /** Trim trailing blank rows. */
    public function trim(): void
    {
        for ($y = $this->height() - 1; $y >= 0 && $this->rowLength($y) === 0; $y--) {
            unset($this->chars[$y], $this->attrs[$y]);
        }
    }
}
