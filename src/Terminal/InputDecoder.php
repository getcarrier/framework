<?php

declare(strict_types=1);

namespace Carrier\Terminal;

/**
 * Turns the raw byte stream from a caller into keys and terminal reports.
 *
 * Handles CSI/SS3 escape sequences, UTF-8 and CP437 input, and the telnet end-of-line
 * rule (CR is Enter; one following LF or NUL is dropped; a lone LF is Enter too).
 */
final class InputDecoder
{
    private const array TILDE_KEYS = [
        1 => KeyCode::Home, 2 => KeyCode::Insert, 3 => KeyCode::Delete, 4 => KeyCode::End,
        5 => KeyCode::PageUp, 6 => KeyCode::PageDown, 7 => KeyCode::Home, 8 => KeyCode::End,
        11 => KeyCode::F1, 12 => KeyCode::F2, 13 => KeyCode::F3, 14 => KeyCode::F4, 15 => KeyCode::F5,
        17 => KeyCode::F6, 18 => KeyCode::F7, 19 => KeyCode::F8, 20 => KeyCode::F9, 21 => KeyCode::F10,
        23 => KeyCode::F11, 24 => KeyCode::F12,
    ];

    private const array FINAL_KEYS = [
        'A' => KeyCode::Up, 'B' => KeyCode::Down, 'C' => KeyCode::Right, 'D' => KeyCode::Left,
        'H' => KeyCode::Home, 'F' => KeyCode::End, 'K' => KeyCode::End, 'Z' => KeyCode::BackTab,
        'P' => KeyCode::F1, 'Q' => KeyCode::F2, 'S' => KeyCode::F4,
    ];

    private string $pending = '';

    private bool $lastWasCr = false;

    public function __construct(public Encoding $encoding = Encoding::Utf8)
    {
    }

    /** @return list<Key|Report|Mouse> */
    public function feed(string $bytes): array
    {
        $this->pending .= $bytes;
        $events = [];
        $i = 0;
        $length = strlen($this->pending);

        while ($i < $length) {
            $byte = $this->pending[$i];
            $ord = ord($byte);

            if ($this->lastWasCr && ($byte === "\n" || $byte === "\0")) {
                $this->lastWasCr = false;
                $i++;
                continue;
            }

            $this->lastWasCr = false;

            if ($byte === "\e") {
                $consumed = $this->escape($i, $events);

                if ($consumed === 0) {
                    break; // incomplete sequence, wait for more bytes
                }

                $i += $consumed;
                continue;
            }

            if ($ord >= 0x80) {
                $consumed = $this->highByte($i, $events);

                if ($consumed === 0) {
                    break;
                }

                $i += $consumed;
                continue;
            }

            $events[] = match (true) {
                $byte === "\r" => $this->enter(),
                $byte === "\n" => new Key(KeyCode::Enter),
                $byte === "\x7F", $byte === "\x08" => new Key(KeyCode::Backspace),
                $byte === "\t" => new Key(KeyCode::Tab),
                $byte === "\0" => null,
                $ord < 0x20 => Key::ctrl(chr($ord + 64)),
                default => Key::char($byte),
            };
            $i++;
        }

        $this->pending = substr($this->pending, $i);

        return array_values(array_filter($events));
    }

    /** A lone ESC (or a stuck partial sequence) is waiting for more bytes. */
    public function hasPending(): bool
    {
        return $this->pending !== '';
    }

    /**
     * Give up waiting: whatever is pending is treated as typed.
     *
     * @return list<Key|Report|Mouse>
     */
    public function flush(): array
    {
        if ($this->pending === '') {
            return [];
        }

        $pending = $this->pending;
        $this->pending = '';

        if ($pending[0] === "\e") {
            return [new Key(KeyCode::Escape), ...$this->feed(substr($pending, 1))];
        }

        return [Key::char('?')];
    }

    private function enter(): Key
    {
        $this->lastWasCr = true;

        return new Key(KeyCode::Enter);
    }

    /**
     * @param list<Key|Report|Mouse|null> $events
     * @return int bytes consumed, 0 when incomplete
     */
    private function escape(int $i, array &$events): int
    {
        $buffer = $this->pending;
        $length = strlen($buffer);

        if ($i + 1 >= $length) {
            return 0;
        }

        $next = $buffer[$i + 1];

        if ($next === 'O') {
            if ($i + 2 >= $length) {
                return 0;
            }

            $final = $buffer[$i + 2];
            $events[] = match ($final) {
                'R' => new Key(KeyCode::F3),
                default => isset(self::FINAL_KEYS[$final]) ? new Key(self::FINAL_KEYS[$final]) : new Key(KeyCode::Escape),
            };

            return 3;
        }

        if ($next !== '[') {
            // ESC followed by something else: Escape, then let the next byte be decoded normally.
            $events[] = new Key(KeyCode::Escape);

            return 1;
        }

        // CSI: parameter bytes 0x30-0x3F, intermediates 0x20-0x2F, final 0x40-0x7E.
        $j = $i + 2;

        while ($j < $length && ($o = ord($buffer[$j])) >= 0x20 && $o <= 0x3F) {
            $j++;

            if ($j - $i > 40) {
                $events[] = new Key(KeyCode::Escape);

                return 1;
            }
        }

        if ($j >= $length) {
            return 0;
        }

        $final = $buffer[$j];

        if (ord($final) < 0x40 || ord($final) > 0x7E) {
            $events[] = new Key(KeyCode::Escape);

            return 1;
        }

        $raw = substr($buffer, $i, $j - $i + 1);
        $paramString = substr($buffer, $i + 2, $j - $i - 2);
        $events[] = $this->csi($paramString, $final, $raw);

        return $j - $i + 1;
    }

    private function csi(string $paramString, string $final, string $raw): Key|Report|Mouse|null
    {
        $prefix = ($paramString !== '' && in_array($paramString[0], ['?', '=', '>', '<'], true)) ? $paramString[0] : '';
        $params = array_map(intval(...), $paramString === '' ? [] : explode(';', ltrim($paramString, '?=><')));

        // SGR mouse: CSI < button ; col ; row M (press) or m (release).
        if ($prefix === '<' && ($final === 'M' || $final === 'm') && count($params) === 3) {
            return new Mouse($params[0], $params[1], $params[2], $final === 'M', $raw);
        }

        if ($final === 'R' && count($params) === 2 && $prefix !== '>') {
            return new Report(Report::CURSOR, $params, $raw);
        }

        if ($final === 'c' && $prefix !== '') {
            return new Report(Report::ATTRIBUTES, $params, $raw);
        }

        if ($final === '~') {
            $code = self::TILDE_KEYS[$params[0] ?? 0] ?? null;

            return $code === null ? null : new Key($code);
        }

        if ($final === 'R' && $params === []) {
            return new Key(KeyCode::F3);
        }

        $code = self::FINAL_KEYS[$final] ?? null;

        return $code === null ? null : new Key($code);
    }

    /**
     * @param list<Key|Report|Mouse|null> $events
     * @return int bytes consumed, 0 when incomplete
     */
    private function highByte(int $i, array &$events): int
    {
        $buffer = $this->pending;
        $ord = ord($buffer[$i]);

        if ($this->encoding === Encoding::Cp437) {
            $events[] = Key::char(Cp437::glyph($ord));

            return 1;
        }

        $need = match (true) {
            ($ord & 0xE0) === 0xC0 => 2,
            ($ord & 0xF0) === 0xE0 => 3,
            ($ord & 0xF8) === 0xF0 => 4,
            default => 1,
        };

        if ($need === 1) {
            // Stray byte in UTF-8 mode: most likely a CP437 terminal; show what it meant.
            $events[] = Key::char(Cp437::glyph($ord));

            return 1;
        }

        if ($i + $need > strlen($buffer)) {
            return 0;
        }

        $char = substr($buffer, $i, $need);
        $events[] = mb_check_encoding($char, 'UTF-8') ? Key::char($char) : Key::char('?');

        return $need;
    }
}
