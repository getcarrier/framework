<?php

declare(strict_types=1);

namespace Carrier\Terminal\Widgets;

use Carrier\Terminal\KeyCode;
use Carrier\Terminal\Terminal;

/**
 * Full-screen message editor (FSE) with word wrap, quoting and a command menu.
 *
 *   arrows, Home/End, PgUp/PgDn move   Enter splits   Backspace/Delete join
 *   Ctrl-Z or Ctrl-S save   Esc opens the command line: (S)ave (A)bort (Q)uote (C)ontinue
 *
 * On a terminal without ANSI it falls back to a line editor ("/s" saves, "/a" aborts).
 */
final class Editor
{
    /** @var list<string> */
    private array $lines;

    private int $row = 0;

    private int $col = 0;

    private int $scroll = 0;

    /**
     * @param list<string> $quote lines offered for quoting
     */
    public function __construct(
        private readonly Terminal $terminal,
        string $initial = '',
        private readonly array $quote = [],
        private readonly int $top = 4,
        private ?int $bottom = null,
        private readonly int $maxLines = 500,
        private readonly string $color = '|07',
        private readonly string $quoteColor = '|03',
    ) {
        $this->lines = $initial === '' ? [''] : explode("\n", str_replace(["\r\n", "\r"], "\n", $initial));
        $this->row = count($this->lines) - 1;
        $this->col = mb_strlen($this->lines[$this->row]);
    }

    /** @return string|null the text, or null if the caller aborted */
    public function run(): ?string
    {
        if (! $this->terminal->info->ansi) {
            return $this->lineMode();
        }

        $this->bottom ??= $this->terminal->info->rows - 1;
        $this->status();
        $this->redraw();

        while (true) {
            $this->place();
            $key = $this->terminal->readKey();

            if ($key === null) {
                continue;
            }

            if ($key->isCtrl('Z') || $key->isCtrl('S')) {
                return $this->result();
            }

            if ($key->is(KeyCode::Escape)) {
                $command = $this->commandLine();

                if ($command === 'S') {
                    return $this->result();
                }

                if ($command === 'A') {
                    return null;
                }

                continue;
            }

            match (true) {
                $key->is(KeyCode::Enter) => $this->newline(),
                $key->is(KeyCode::Backspace) => $this->backspace(),
                $key->is(KeyCode::Delete) => $this->delete(),
                $key->is(KeyCode::Left) => $this->moveTo($this->row, $this->col - 1),
                $key->is(KeyCode::Right) => $this->moveTo($this->row, $this->col + 1),
                $key->is(KeyCode::Up) => $this->moveTo($this->row - 1, $this->col),
                $key->is(KeyCode::Down) => $this->moveTo($this->row + 1, $this->col),
                $key->is(KeyCode::Home), $key->isCtrl('A') => $this->moveTo($this->row, 0),
                $key->is(KeyCode::End), $key->isCtrl('E') => $this->moveTo($this->row, PHP_INT_MAX),
                $key->is(KeyCode::PageUp) => $this->moveTo($this->row - $this->height(), $this->col),
                $key->is(KeyCode::PageDown) => $this->moveTo($this->row + $this->height(), $this->col),
                $key->isCtrl('Y') => $this->deleteLine(),
                $key->is(KeyCode::Tab) => $this->insert('    '),
                $key->isChar() => $this->insert($key->char),
                default => null,
            };
        }
    }

    // ------------------------------------------------------------- editing

    private function insert(string $text): void
    {
        $line = $this->lines[$this->row];
        $this->lines[$this->row] = mb_substr($line, 0, $this->col) . $text . mb_substr($line, $this->col);
        $this->col += mb_strlen($text);

        if (mb_strwidth($this->lines[$this->row]) > $this->width()) {
            $this->wrapLine();

            return;
        }

        if ($this->col === mb_strlen($this->lines[$this->row]) && mb_strlen($text) === 1) {
            $this->terminal->text($text); // typing at the end of a line: just echo

            return;
        }

        $this->drawLine($this->row);
    }

    /** Move the overflowing last word of the current line onto the next line. */
    private function wrapLine(): void
    {
        $line = $this->lines[$this->row];
        $break = mb_strrpos(mb_substr($line, 0, $this->width()), ' ');
        $break = $break === false || $break === 0 ? $this->width() : $break;
        $head = rtrim(mb_substr($line, 0, $break));
        $tail = ltrim(mb_substr($line, $break));

        if (count($this->lines) >= $this->maxLines) {
            $this->lines[$this->row] = mb_substr($line, 0, $this->width());
            $this->col = min($this->col, mb_strlen($this->lines[$this->row]));
            $this->drawLine($this->row);

            return;
        }

        $this->lines[$this->row] = $head;
        array_splice($this->lines, $this->row + 1, 0, [$tail]);

        if ($this->col > mb_strlen($head)) {
            $removed = mb_strlen($line) - mb_strlen($tail);
            $this->col = max(0, min(mb_strlen($tail), $this->col - $removed));
            $this->row++;
        }

        $this->ensureVisible() || $this->redrawFrom($this->row - 1);
    }

    private function newline(): void
    {
        if (count($this->lines) >= $this->maxLines) {
            $this->terminal->bell();

            return;
        }

        $line = $this->lines[$this->row];
        $this->lines[$this->row] = mb_substr($line, 0, $this->col);
        array_splice($this->lines, $this->row + 1, 0, [mb_substr($line, $this->col)]);
        $this->row++;
        $this->col = 0;
        $this->ensureVisible() || $this->redrawFrom($this->row - 1);
    }

    private function backspace(): void
    {
        if ($this->col > 0) {
            $line = $this->lines[$this->row];
            $this->lines[$this->row] = mb_substr($line, 0, $this->col - 1) . mb_substr($line, $this->col);
            $this->col--;
            $this->drawLine($this->row);

            return;
        }

        if ($this->row === 0) {
            return;
        }

        $previous = $this->lines[$this->row - 1];
        $this->lines[$this->row - 1] = $previous . $this->lines[$this->row];
        array_splice($this->lines, $this->row, 1);
        $this->row--;
        $this->col = mb_strlen($previous);

        if (mb_strwidth($this->lines[$this->row]) > $this->width()) {
            $this->wrapLine();
        }

        $this->ensureVisible() || $this->redrawFrom($this->row);
    }

    private function delete(): void
    {
        $line = $this->lines[$this->row];

        if ($this->col < mb_strlen($line)) {
            $this->lines[$this->row] = mb_substr($line, 0, $this->col) . mb_substr($line, $this->col + 1);
            $this->drawLine($this->row);

            return;
        }

        if (isset($this->lines[$this->row + 1])) {
            $this->moveTo($this->row + 1, 0);
            $this->backspace();
        }
    }

    private function deleteLine(): void
    {
        if (count($this->lines) === 1) {
            $this->lines = [''];
        } else {
            array_splice($this->lines, $this->row, 1);
            $this->row = min($this->row, count($this->lines) - 1);
        }

        $this->col = min($this->col, mb_strlen($this->lines[$this->row]));
        $this->ensureVisible() || $this->redrawFrom($this->row);
    }

    private function moveTo(int $row, int $col): void
    {
        $this->row = max(0, min(count($this->lines) - 1, $row));
        $this->col = max(0, min(mb_strlen($this->lines[$this->row]), $col));
        $this->ensureVisible();
    }

    private function insertQuote(): void
    {
        $quoted = array_map(static fn (string $l) => '> ' . $l, $this->quote);

        if ($quoted === []) {
            return;
        }

        if ($this->lines[$this->row] !== '') {
            $this->row++;
            array_splice($this->lines, $this->row, 0, ['']);
        }

        array_splice($this->lines, $this->row, 0, $quoted);
        $this->row += count($quoted);
        $this->col = 0;
        $this->ensureVisible();
        $this->redraw();
    }

    // ------------------------------------------------------------ drawing

    private function height(): int
    {
        return (int) $this->bottom - $this->top + 1;
    }

    private function width(): int
    {
        return min(79, $this->terminal->info->cols - 1);
    }

    /** Scroll so the cursor row is on screen. Returns true if it redrew everything. */
    private function ensureVisible(): bool
    {
        if ($this->row < $this->scroll) {
            $this->scroll = $this->row;
        } elseif ($this->row >= $this->scroll + $this->height()) {
            $this->scroll = $this->row - $this->height() + 1;
        } else {
            return false;
        }

        $this->redraw();

        return true;
    }

    private function redraw(): void
    {
        $this->redrawFrom($this->scroll);
    }

    private function redrawFrom(int $from): void
    {
        for ($row = max($from, $this->scroll); $row < $this->scroll + $this->height(); $row++) {
            $this->drawLine($row);
        }
    }

    private function drawLine(int $row): void
    {
        if ($row < $this->scroll || $row >= $this->scroll + $this->height()) {
            return;
        }

        $line = $this->lines[$row] ?? null;
        $this->terminal->gotoXY(1, $this->top + $row - $this->scroll)->clearEol();

        if ($line !== null) {
            $this->terminal->write(str_starts_with($line, '>') ? $this->quoteColor : $this->color)->text($line);
        }
    }

    private function place(): void
    {
        $prefix = mb_substr($this->lines[$this->row], 0, $this->col);
        $this->terminal->gotoXY(1 + mb_strwidth($prefix), $this->top + $this->row - $this->scroll);
    }

    private function status(): void
    {
        $this->terminal->gotoXY(1, $this->top - 1)->write(
            '|08' . str_repeat("\u{2500}", 3) . ' |07Ctrl-Z|08 save  |07Esc|08 menu  |07Ctrl-Y|08 delete line'
            . ($this->quote !== [] ? '  |07Esc Q|08 quote' : '') . ' |08' . str_repeat("\u{2500}", 20) . '|07',
        );
    }

    private function commandLine(): ?string
    {
        $row = (int) $this->bottom + 1;
        $this->terminal->gotoXY(1, $row)->clearEol()->write('|00|23 Editor |07|16 |15S|07ave  |15A|07bort  ' . ($this->quote !== [] ? '|15Q|07uote  ' : '') . '|15C|07ontinue |08» |15');
        $choice = $this->terminal->hotkey($this->quote !== [] ? 'SAQC' : 'SAC', escapable: true);

        if ($choice === 'A' && ! $this->terminal->gotoXY(1, $row)->clearEol()->confirm('|12Abort this message?', false)) {
            $choice = 'C';
        }

        $this->terminal->gotoXY(1, $row)->clearEol();

        if ($choice === 'Q') {
            $this->insertQuote();
        }

        return $choice;
    }

    private function result(): string
    {
        while ($this->lines !== [] && trim((string) end($this->lines)) === '') {
            array_pop($this->lines);
        }

        return implode("\n", $this->lines);
    }

    private function lineMode(): ?string
    {
        $this->terminal->writeln('|07Enter your message. |15/s|07 on a line by itself saves, |15/a|07 aborts, |15/q|07 quotes.');
        $lines = $this->lines === [''] ? [] : $this->lines;

        while (count($lines) < $this->maxLines) {
            $this->terminal->write(sprintf('|08%3d: |07', count($lines) + 1));
            $line = (string) $this->terminal->readLine(max: 79);
            $this->terminal->writeln();

            match (strtolower(trim($line))) {
                '/s' => null,
                '/a' => null,
                '/q' => array_push($lines, ...array_map(static fn ($l) => '> ' . $l, $this->quote)),
                default => $lines[] = $line,
            };

            if (strtolower(trim($line)) === '/s') {
                return implode("\n", $lines);
            }

            if (strtolower(trim($line)) === '/a') {
                return null;
            }
        }

        return implode("\n", $lines);
    }
}
