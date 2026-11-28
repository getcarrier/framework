<?php

declare(strict_types=1);

namespace Carrier\Terminal\Widgets;

use Amp\Cancellation;
use Carrier\Terminal\Key;
use Carrier\Terminal\KeyCode;
use Carrier\Terminal\Mouse;
use Carrier\Terminal\PipeCodes;
use Carrier\Terminal\Terminal;

/**
 * A lightbar over items placed anywhere on screen: a vertical list, a horizontal bar or a grid.
 * Arrows move between items by position; Enter picks; an item's hotkey picks it at once. With
 * mouse tracking on, a click or tap picks an item and the wheel moves the bar.
 */
final class Lightbar
{
    public int $selected = 0;

    /**
     * @param list<LightbarItem> $items
     */
    public function __construct(
        private readonly Terminal $terminal,
        private readonly array $items,
        private readonly string $normal = '|07|16',
        private readonly string $focus = '|00|23',
        int $selected = 0,
    ) {
        $this->selected = max(0, min(count($items) - 1, $selected));
    }

    public function draw(): void
    {
        foreach ($this->items as $i => $item) {
            $this->drawItem($i, $i === $this->selected);
        }

        $this->terminal->write('|07|16');
    }

    /**
     * @param list<KeyCode|string> $passKeys keys returned to the caller instead of handled here
     * @return int|Key|null index of the chosen item, a pass-through key, or null for Escape
     */
    public function run(?Cancellation $cancellation = null, array $passKeys = []): int|Key|null
    {
        if ($this->items === []) {
            return null;
        }

        $this->terminal->hideCursor();
        $this->draw();

        try {
            while (true) {
                $key = $this->terminal->readInput(cancellation: $cancellation);

                if ($key === null) {
                    continue;
                }

                // A click or tap on an item picks it; the wheel moves the bar.
                if ($key instanceof Mouse) {
                    if ($key->isClick() && ($hit = $this->itemAt($key->col, $key->row)) !== null) {
                        $this->move($hit);

                        return $hit;
                    }

                    if ($key->isWheelUp() || $key->isWheelDown()) {
                        $this->move($this->neighbour(0, $key->isWheelUp() ? -1 : 1));
                    }

                    continue;
                }

                foreach ($passKeys as $pass) {
                    if (($pass instanceof KeyCode && $key->is($pass)) || (is_string($pass) && $key->isChar($pass))) {
                        return $key;
                    }
                }

                $target = match (true) {
                    $key->is(KeyCode::Enter) => 'select',
                    $key->is(KeyCode::Escape) => 'escape',
                    $key->is(KeyCode::Up) => $this->neighbour(0, -1),
                    $key->is(KeyCode::Down) => $this->neighbour(0, 1),
                    $key->is(KeyCode::Left) => $this->neighbour(-1, 0),
                    $key->is(KeyCode::Right), $key->is(KeyCode::Tab) => $this->neighbour(1, 0),
                    $key->is(KeyCode::Home), $key->is(KeyCode::PageUp) => 0,
                    $key->is(KeyCode::End), $key->is(KeyCode::PageDown) => count($this->items) - 1,
                    $key->isChar() => $this->hotkey($key->upper()),
                    default => null,
                };

                if ($target === 'select') {
                    return $this->selected;
                }

                if ($target === 'escape') {
                    return null;
                }

                if (is_array($target)) {
                    $this->move($target[0]);

                    return $target[0];
                }

                if (is_int($target)) {
                    $this->move($target);
                }
            }
        } finally {
            $this->terminal->showCursor();
        }
    }

    /** The item drawn at a screen position, if any. */
    public function itemAt(int $col, int $row): ?int
    {
        foreach ($this->items as $i => $item) {
            if ($item->row === $row && $col >= $item->col && $col < $item->col + max(1, $item->width)) {
                return $i;
            }
        }

        return null;
    }

    private function move(int $index): void
    {
        if ($index === $this->selected) {
            return;
        }

        $this->drawItem($this->selected, false);
        $this->selected = $index;
        $this->drawItem($index, true);
    }

    /** @return array{int}|null */
    private function hotkey(string $char): ?array
    {
        foreach ($this->items as $i => $item) {
            if ($item->key !== null && strtoupper($item->key) === $char) {
                return [$i];
            }
        }

        return null;
    }

    /** The nearest item in a direction, by screen position; wraps to the previous/next item. */
    private function neighbour(int $dx, int $dy): int
    {
        $current = $this->items[$this->selected];
        $best = null;
        $bestScore = PHP_INT_MAX;

        foreach ($this->items as $i => $item) {
            if ($i === $this->selected) {
                continue;
            }

            $ddx = $item->col - $current->col;
            $ddy = $item->row - $current->row;

            $inDirection = $dy !== 0 ? ($ddy * $dy > 0 && abs($ddx) < 8) : ($ddx * $dx > 0 && abs($ddy) <= 1);

            if (! $inDirection) {
                continue;
            }

            $score = abs($ddx) + abs($ddy) * 4;

            if ($score < $bestScore) {
                $bestScore = $score;
                $best = $i;
            }
        }

        if ($best !== null) {
            return $best;
        }

        $step = ($dx + $dy) > 0 ? 1 : -1;

        return ($this->selected + $step + count($this->items)) % count($this->items);
    }

    private function drawItem(int $index, bool $focus): void
    {
        $item = $this->items[$index];
        $label = PipeCodes::pad(PipeCodes::strip($item->label), 'R', $item->width);

        $this->terminal
            ->gotoXY($item->col, $item->row)
            ->write($focus ? ($item->focus ?? $this->focus) : ($item->normal ?? $this->normal))
            ->text($label);
    }
}
