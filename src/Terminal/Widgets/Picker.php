<?php

declare(strict_types=1);

namespace Carrier\Terminal\Widgets;

use Carrier\Terminal\Key;
use Carrier\Terminal\KeyCode;
use Carrier\Terminal\Mouse;
use Carrier\Terminal\PipeCodes;
use Carrier\Terminal\Terminal;

/**
 * A scrolling lightbar list: message lists, user lists, door lists.
 * Rows are pipe-coded strings; the focused row is drawn in the focus colour.
 */
final class Picker
{
    public int $selected = 0;

    private int $offset = 0;

    /** @param list<string> $rows */
    public function __construct(
        private readonly Terminal $terminal,
        private array $rows,
        private readonly int $top,
        private readonly int $height,
        private readonly int $col = 1,
        private readonly ?int $width = null,
        private readonly string $focus = '|15|17',
        int $selected = 0,
    ) {
        $this->selected = max(0, min(count($rows) - 1, $selected));
        $this->offset = max(0, $this->selected - $height + 1);
    }

    /**
     * @param list<string|KeyCode> $passKeys keys handed back to the caller (e.g. 'D' for delete)
     * @return int|Key|null chosen row index, a pass-through key, or null for Escape/Q
     */
    public function run(array $passKeys = []): int|Key|null
    {
        if ($this->rows === []) {
            return null;
        }

        $this->terminal->hideCursor();
        $this->draw();

        try {
            while (true) {
                $key = $this->terminal->readInput();

                if ($key === null) {
                    continue;
                }

                // A click or tap on a row picks it; the wheel moves through the list.
                if ($key instanceof Mouse) {
                    $row = $key->row - $this->top;

                    if ($key->isClick() && $row >= 0 && $row < $this->height && $key->col >= $this->col && $this->offset + $row < count($this->rows)) {
                        $this->move($this->offset + $row);

                        return $this->selected;
                    }

                    if ($key->isWheelUp() || $key->isWheelDown()) {
                        $this->move(max(0, min(count($this->rows) - 1, $this->selected + ($key->isWheelUp() ? -1 : 1))));
                    }

                    continue;
                }

                foreach ($passKeys as $pass) {
                    if (($pass instanceof KeyCode && $key->is($pass)) || (is_string($pass) && $key->isChar($pass))) {
                        return $key;
                    }
                }

                $last = count($this->rows) - 1;
                $target = match (true) {
                    $key->is(KeyCode::Enter) => -1,
                    $key->is(KeyCode::Escape), $key->isChar('Q') => -2,
                    $key->is(KeyCode::Up), $key->isChar('K') => max(0, $this->selected - 1),
                    $key->is(KeyCode::Down), $key->isChar('J') => min($last, $this->selected + 1),
                    $key->is(KeyCode::PageUp) => max(0, $this->selected - $this->height),
                    $key->is(KeyCode::PageDown), $key->isChar(' ') => min($last, $this->selected + $this->height),
                    $key->is(KeyCode::Home) => 0,
                    $key->is(KeyCode::End) => $last,
                    default => null,
                };

                if ($target === -1) {
                    return $this->selected;
                }

                if ($target === -2) {
                    return null;
                }

                if ($target !== null) {
                    $this->move($target);
                }
            }
        } finally {
            $this->terminal->showCursor()->reset();
        }
    }

    /** Replace a row's text (after marking a message read, for example) and redraw it. */
    public function update(int $index, string $row): void
    {
        $this->rows[$index] = $row;

        if ($index >= $this->offset && $index < $this->offset + $this->height) {
            $this->drawRow($index);
        }
    }

    public function draw(): void
    {
        for ($i = 0; $i < $this->height; $i++) {
            $index = $this->offset + $i;
            $this->terminal->gotoXY($this->col, $this->top + $i)->reset();

            if (isset($this->rows[$index])) {
                $this->drawRow($index);
            } else {
                $this->terminal->text(str_repeat(' ', $this->width()));
            }
        }
    }

    private function move(int $target): void
    {
        $previous = $this->selected;
        $this->selected = $target;

        if ($target < $this->offset) {
            $this->offset = $target;
            $this->draw();
        } elseif ($target >= $this->offset + $this->height) {
            $this->offset = $target - $this->height + 1;
            $this->draw();
        } else {
            $this->drawRow($previous);
            $this->drawRow($target);
        }
    }

    private function drawRow(int $index): void
    {
        $row = $this->offset > $index || $index >= $this->offset + $this->height ? null : $this->rows[$index];

        if ($row === null) {
            return;
        }

        $width = $this->width();
        $this->terminal->gotoXY($this->col, $this->top + $index - $this->offset);

        if ($index === $this->selected) {
            $plain = PipeCodes::strip($row);
            $this->terminal->write($this->focus)->text(PipeCodes::pad(mb_strimwidth($plain, 0, $width), 'R', $width))->reset();

            return;
        }

        $visible = PipeCodes::length($row);
        $this->terminal->reset()->write($row . '|07|16')->text(str_repeat(' ', max(0, $width - $visible)));
    }

    private function width(): int
    {
        return $this->width ?? min(80, $this->terminal->info->cols) - $this->col;
    }
}
