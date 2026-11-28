<?php

declare(strict_types=1);

namespace Carrier\Terminal;

use Amp\Cancellation;
use Amp\CancelledException;
use Amp\CompositeCancellation;
use Amp\TimeoutCancellation;
use Carrier\Transport\Connection;

use function Amp\delay;

/**
 * Everything a module does with the caller's screen and keyboard.
 *
 * Text passed to write()/writeln() may contain pipe codes and MCI codes; text() is literal.
 * All text is UTF-8 inside the BBS and is converted to CP437 on the way out when needed.
 */
final class Terminal
{
    /** Keys served from the typeahead queue between yields to the other callers. */
    private const int YIELD_EVERY = 64;

    /** Typeahead kept at most; anything older is dropped. */
    private const int MAX_QUEUED = 1024;

    public readonly TerminalInfo $info;

    public readonly InputDecoder $decoder;

    /** Current output attribute, kept in step with the pipe codes written. */
    public readonly Attr $attr;

    /** Resolves MCI display codes (|UN, %BN ...) for the current session. */
    public ?\Closure $mci = null;

    /** Emulated line speed in bits per second; 0 sends at full speed. */
    public int $baud = 0;

    /** Seconds without input before the caller is disconnected; 0 disables. */
    public int $idleTimeout = 0;

    public string $passwordChar = '*';

    public string $pausePrompt = '|08[ |07Press any key |08]';

    public float $lastInputAt;

    /** @var list<Key|Report|Mouse> */
    private array $events = [];

    /** Keys served from the typeahead queue, counted to yield to other callers regularly. */
    private int $served = 0;

    private bool $mouseOn = false;

    public function __construct(public readonly Connection $connection)
    {
        $this->info = $connection->info();
        $this->decoder = new InputDecoder($this->info->encoding);
        $this->attr = new Attr();
        $this->lastInputAt = microtime(true);
    }

    // ---------------------------------------------------------------- output

    /** Write text containing pipe and MCI codes. */
    public function write(string $text): self
    {
        foreach (PipeCodes::render($text, $this->attr, $this->mci, $this->colors()) as $part) {
            match ($part) {
                PipeAction::Pause => $this->pause(),
                PipeAction::WaitKey => $this->readKey(),
                PipeAction::WaitEnter => $this->waitForEnter(),
                PipeAction::Delay => delay(0.5),
                default => $this->send($part),
            };
        }

        return $this;
    }

    public function writeln(string $text = ''): self
    {
        return $this->write($text . "\r\n");
    }

    /** Write text literally: no pipe or MCI codes, escape characters removed. */
    public function text(string $text): self
    {
        $this->send(str_replace("\e", '', $text));

        return $this;
    }

    /** Write UTF-8 output (which may contain escape sequences) without pipe processing. */
    public function raw(string $text): self
    {
        $this->send($text);

        return $this;
    }

    /** Write bytes exactly as given, bypassing charset conversion. */
    public function bytes(string $bytes): self
    {
        $this->connection->write($bytes);

        return $this;
    }

    public function cls(): self
    {
        $this->attr->reset();

        return $this->raw(Ansi::RESET . Ansi::CLEAR);
    }

    public function gotoXY(int $col, int $row): self
    {
        return $this->raw(Ansi::goto($col, $row));
    }

    public function clearEol(): self
    {
        return $this->raw(Ansi::CLEAR_EOL);
    }

    public function color(int $fg, ?int $bg = null): self
    {
        $this->attr->fg = $fg;

        if ($bg !== null) {
            $this->attr->bg = $bg;
        }

        return $this->raw($this->attr->sgr($this->colors()));
    }

    public function reset(): self
    {
        $this->attr->reset();

        return $this->raw(Ansi::RESET);
    }

    public function hideCursor(): self
    {
        return $this->raw(Ansi::HIDE_CURSOR);
    }

    public function showCursor(): self
    {
        return $this->raw(Ansi::SHOW_CURSOR);
    }

    public function bell(): self
    {
        return $this->raw("\x07");
    }

    /** Write a line centred on the screen. */
    public function center(string $text, ?int $width = null): self
    {
        $width ??= min(80, $this->info->cols);
        $pad = max(0, intdiv($width - PipeCodes::length($text), 2));

        return $this->writeln(str_repeat(' ', $pad) . $text);
    }

    /** How colours are sent: the caller's own choice, or a guess from what the terminal reported. */
    public function colors(): ColorMode
    {
        return $this->info->colorMode ?? match (true) {
            $this->info->cterm => ColorMode::CTerm,
            ! $this->info->iceColors => ColorMode::Bold,
            $this->info->type === 'xterm.js' => ColorMode::Aixterm, // the web client's palette is already VGA
            default => ColorMode::detect($this->info->type, $this->info->colorTerm),
        };
    }

    public function encode(string $text): string
    {
        return $this->info->encoding === Encoding::Cp437 ? Cp437::encode($text) : $text;
    }

    private function send(string $text): void
    {
        if ($text === '') {
            return;
        }

        $bytes = $this->encode($text);

        if ($this->baud <= 0) {
            $this->connection->write($bytes);

            return;
        }

        // Emulate a modem: 10 bits per byte on the wire, flushed 30 times a second.
        $chunk = max(1, intdiv($this->baud, 300));

        foreach (str_split($bytes, $chunk) as $piece) {
            if ($this->connection->isClosed()) {
                return;
            }

            $this->connection->write($piece);
            delay(1 / 30);
        }
    }

    // ----------------------------------------------------------------- input

    /**
     * Wait for a key. Returns null when $timeout (seconds) passes first.
     *
     * @throws Disconnected when the caller hangs up or the idle timeout passes
     * @throws CancelledException when $cancellation is requested (e.g. an incoming node message)
     */
    public function readKey(?float $timeout = null, ?Cancellation $cancellation = null): ?Key
    {
        $event = $this->readEvent($timeout, $cancellation, mouse: false);

        return $event instanceof Key ? $event : null;
    }

    /**
     * Like {@see readKey()}, but also returns mouse reports: clicks, taps and wheel turns, once
     * {@see enableMouse()} has turned tracking on. readKey() drops them.
     *
     * @throws Disconnected when the caller hangs up or the idle timeout passes
     * @throws CancelledException when $cancellation is requested
     */
    public function readInput(?float $timeout = null, ?Cancellation $cancellation = null): Key|Mouse|null
    {
        return $this->readEvent($timeout, $cancellation, mouse: true);
    }

    /** Ask the terminal to report clicks and taps (SGR mouse), if it is known to support it. */
    public function enableMouse(): self
    {
        if ($this->info->mouse && ! $this->mouseOn) {
            $this->raw("\e[?1000h\e[?1006h");
            $this->mouseOn = true;
        }

        return $this;
    }

    public function disableMouse(): self
    {
        if ($this->mouseOn) {
            $this->raw("\e[?1006l\e[?1000l");
            $this->mouseOn = false;
        }

        return $this;
    }

    public function mouseEnabled(): bool
    {
        return $this->mouseOn;
    }

    private function readEvent(?float $timeout, ?Cancellation $cancellation, bool $mouse): Key|Mouse|null
    {
        $deadline = $timeout !== null ? microtime(true) + $timeout : null;

        while (true) {
            while ($this->events !== []) {
                $event = array_shift($this->events);

                if ($mouse && $event instanceof Mouse && ($event->isClick() || $event->isWheelUp() || $event->isWheelDown())) {
                    return $event;
                }

                if ($event instanceof Key) {
                    // Typed-ahead keys are served without waiting on the connection; let the other
                    // callers run every so often so a paste or a flood can't hold the event loop.
                    if (++$this->served % self::YIELD_EVERY === 0) {
                        \Amp\delay(0);
                    }

                    return $event;
                }
            }

            $now = microtime(true);
            $idleAt = $this->idleTimeout > 0 ? $this->lastInputAt + $this->idleTimeout : null;

            if ($idleAt !== null && $now >= $idleAt) {
                throw Disconnected::idle();
            }

            if ($deadline !== null && $now >= $deadline) {
                return null;
            }

            $wait = match (true) {
                $deadline !== null && $idleAt !== null => min($deadline, $idleAt) - $now,
                $deadline !== null => $deadline - $now,
                $idleAt !== null => $idleAt - $now,
                default => null,
            };

            $this->fill($wait, $cancellation);
        }
    }

    /** True when a key is already waiting (lets games poll without blocking). */
    public function hasKey(): bool
    {
        if ($this->events === []) {
            $this->fill(0.001, null);
        }

        foreach ($this->events as $event) {
            if ($event instanceof Key) {
                return true;
            }
        }

        return false;
    }

    /** Throw away typed-ahead keys. */
    public function flushInput(): void
    {
        $this->events = array_values(array_filter($this->events, static fn ($e) => ! $e instanceof Key));
    }

    /** Wait for a terminal report, keeping any keys typed meanwhile. */
    public function readReport(string $kind, float $timeout): ?Report
    {
        $deadline = microtime(true) + $timeout;

        while (true) {
            foreach ($this->events as $i => $event) {
                if ($event instanceof Report && $event->kind === $kind) {
                    array_splice($this->events, $i, 1);

                    return $event;
                }
            }

            $remaining = $deadline - microtime(true);

            if ($remaining <= 0) {
                return null;
            }

            $this->fill($remaining, null);
        }
    }

    /** Read one chunk from the connection into the event queue. Returns false on timeout. */
    private function fill(?float $timeout, ?Cancellation $cancellation): bool
    {
        if ($this->decoder->hasPending()) {
            $timeout = min($timeout ?? 0.08, 0.08);
        }

        $cancellations = array_filter([$cancellation, $timeout !== null ? new TimeoutCancellation(max(0.001, $timeout)) : null]);
        $combined = match (count($cancellations)) {
            0 => null,
            1 => array_first($cancellations),
            default => new CompositeCancellation(...$cancellations),
        };

        try {
            $data = $this->connection->read($combined);
        } catch (CancelledException $e) {
            if ($cancellation?->isRequested()) {
                throw $e;
            }

            if ($this->decoder->hasPending()) {
                array_push($this->events, ...$this->decoder->flush());

                return true;
            }

            return false;
        }

        if ($data === null) {
            throw Disconnected::hangup();
        }

        $this->lastInputAt = microtime(true);
        array_push($this->events, ...$this->decoder->feed($data));

        if (count($this->events) > self::MAX_QUEUED) {
            $this->events = array_slice($this->events, -self::MAX_QUEUED); // drop the oldest typeahead
        }

        return true;
    }

    // ------------------------------------------------------------ line input

    /**
     * Read a line with basic editing (backspace, ^U clear, ^W delete word).
     *
     * @param string|null $mask   character echoed instead of what is typed (passwords)
     * @param string|null $allow  regex character class of accepted characters, e.g. 'A-Za-z0-9_'
     * @param int|null    $field  draw an input field this wide using $fieldColor
     * @return string|null null when $escapable and the caller pressed Escape
     */
    public function readLine(
        int $max = 60,
        ?string $mask = null,
        string $default = '',
        ?string $allow = null,
        bool $upper = false,
        bool $escapable = false,
        ?int $field = null,
        ?string $fieldColor = '|15|17',
    ): ?string {
        $chars = mb_str_split($default);
        $width = $field ?? 0;

        if ($width > 0) {
            $this->write((string) $fieldColor)->raw(Ansi::SAVE . str_repeat(' ', $width) . Ansi::RESTORE);
        }

        $this->echo(implode('', $chars), $mask);

        while (true) {
            $key = $this->readKey();

            if ($key === null) {
                continue;
            }

            if ($key->is(KeyCode::Enter)) {
                break;
            }

            if ($key->is(KeyCode::Escape) && $escapable) {
                $this->erase(count($chars));

                return null;
            }

            if ($key->is(KeyCode::Backspace, KeyCode::Left, KeyCode::Delete)) {
                if ($chars !== []) {
                    array_pop($chars);
                    $this->erase(1);
                }
                continue;
            }

            if ($key->isCtrl('U') || $key->isCtrl('X')) {
                $this->erase(count($chars));
                $chars = [];
                continue;
            }

            if ($key->isCtrl('W')) {
                $erase = 0;

                while ($chars !== [] && end($chars) === ' ') {
                    array_pop($chars);
                    $erase++;
                }

                while ($chars !== [] && end($chars) !== ' ') {
                    array_pop($chars);
                    $erase++;
                }

                $this->erase($erase);
                continue;
            }

            if (! $key->isChar() || count($chars) >= $max) {
                continue;
            }

            $char = $upper ? mb_strtoupper($key->char) : $key->char;

            if ($allow !== null && ! preg_match('/^[' . $allow . ']$/u', $char)) {
                continue;
            }

            $chars[] = $char;
            $this->echo($char, $mask);
        }

        if ($width > 0) {
            $this->reset();
        }

        return implode('', $chars);
    }

    private function echo(string $text, ?string $mask): void
    {
        if ($text === '') {
            return;
        }

        $this->text($mask === null ? $text : str_repeat($mask, mb_strlen($text)));
    }

    private function erase(int $count): void
    {
        if ($count > 0) {
            $this->raw(str_repeat("\x08 \x08", $count));
        }
    }

    /** Show a prompt and read a line. */
    public function ask(string $prompt, int $max = 60, string $default = '', ?string $allow = null, bool $escapable = false): ?string
    {
        $this->write($prompt);

        return $this->readLine(max: $max, default: $default, allow: $allow, escapable: $escapable);
    }

    public function password(string $prompt, int $max = 40): string
    {
        $this->write($prompt);

        return (string) $this->readLine(max: $max, mask: $this->passwordChar);
    }

    /** Yes/no question; Enter takes the default. */
    public function confirm(string $question, bool $default = true): bool
    {
        $this->write($question . ($default ? ' |08[|15Y|07/n|08]|07 ' : ' |08[|07y/|15N|08]|07 '));

        while (true) {
            $key = $this->readKey();

            $answer = match (true) {
                $key === null => null,
                $key->is(KeyCode::Enter) => $default,
                $key->isChar('Y') => true,
                $key->isChar('N') => false,
                default => null,
            };

            if ($answer !== null) {
                $this->writeln($answer ? '|15Yes|07' : '|15No|07');

                return $answer;
            }
        }
    }

    /**
     * Wait for one of the given hotkeys (case-insensitive). Returns it upper-cased,
     * "\r" for Enter when "\r" is in $keys, or null for Escape when $escapable.
     */
    public function hotkey(string $keys, bool $escapable = false, ?Cancellation $cancellation = null): ?string
    {
        $allowed = mb_str_split(mb_strtoupper($keys));
        $enter = in_array("\r", $allowed, true);

        while (true) {
            $key = $enter ? $this->readInput(cancellation: $cancellation) : $this->readKey(cancellation: $cancellation);

            if ($key === null) {
                continue;
            }

            // Where Enter is an answer, a click or tap gives it.
            if ($key instanceof Mouse) {
                if ($key->isClick()) {
                    return "\r";
                }

                continue;
            }

            if ($key->is(KeyCode::Escape) && $escapable) {
                return null;
            }

            if ($key->is(KeyCode::Enter) && in_array("\r", $allowed, true)) {
                return "\r";
            }

            if ($key->isChar() && in_array($key->upper(), $allowed, true)) {
                return $key->upper();
            }
        }
    }

    public function pause(?string $prompt = null): void
    {
        $saved = $this->attr->copy();
        $this->write($prompt ?? $this->pausePrompt);

        // Any key, or a click or tap anywhere.
        while (! ($event = $this->readInput()) instanceof Key && ! ($event instanceof Mouse && $event->isClick())) {
        }

        $this->raw("\r" . Ansi::RESET . Ansi::CLEAR_EOL);
        [$this->attr->fg, $this->attr->bg, $this->attr->blink] = [$saved->fg, $saved->bg, $saved->blink];
        $this->raw($this->attr->sgr($this->colors()));
    }

    private function waitForEnter(): void
    {
        while (! ($this->readKey()?->is(KeyCode::Enter) ?? false)) {
            // keep waiting
        }
    }

    // -------------------------------------------------------------- probing

    /**
     * Probe the terminal: ANSI support, screen size, UTF-8 vs CP437, CTerm.
     *
     * One burst, as Synchronet does: jump to the far corner and ask where we are (size),
     * print U+2060 at column 1 and ask again (a UTF-8 terminal stays below column 3, a CP437
     * one draws three glyphs), then ask for device attributes (CTerm identifies itself).
     */
    public function probe(float $timeout = 1.5): void
    {
        $this->bytes("\r\e[s\e[255B\e[255C\e[6n\e[u\r\xE2\x81\xA0\e[6n\r\e[K\e[0c");

        $size = $this->readReport(Report::CURSOR, $timeout);

        if ($size === null) {
            $this->info->ansi = false;

            return;
        }

        $this->info->ansi = true;
        $width = $this->readReport(Report::CURSOR, 0.6);
        $attributes = $this->readReport(Report::ATTRIBUTES, 0.5);
        $brokenCpr = $size->row() <= 1 && $size->col() <= 1;

        if (! $this->info->sizeReported && $this->plausible($size)) {
            $this->info->resize($size->col(), $size->row());
        }

        if (! $this->info->encodingReported) {
            $this->info->encoding = match (true) {
                $brokenCpr => Encoding::Cp437,
                $width !== null && $width->col() >= 3 => Encoding::Cp437,
                default => Encoding::Utf8,
            };
            $this->decoder->encoding = $this->info->encoding;
        }

        if ($attributes?->isCTerm()) {
            $this->info->cterm = true;
            $this->info->type = $this->info->type === 'unknown' ? 'syncterm' : $this->info->type;
            $this->bytes("\e[?33h"); // blink attribute selects bright backgrounds (iCE)
        }
    }

    private function plausible(Report $report): bool
    {
        return $report->col() >= 20 && $report->row() >= 10
            && ! in_array($report->col(), [231, 255, 999], true)
            && ! in_array($report->row(), [231, 255, 999], true);
    }
}
