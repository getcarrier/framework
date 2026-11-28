<?php

declare(strict_types=1);

namespace Carrier\Terminal;

/**
 * What we know about the caller's terminal. Transports fill in what they negotiate
 * (telnet NAWS/TTYPE, SSH pty-req, websocket hello); probes fill in the rest.
 */
final class TerminalInfo
{
    public string $type = 'unknown';

    public int $cols = 80 {
        set => max(20, min(400, $value));
    }

    public int $rows = 24 {
        set => max(8, min(200, $value));
    }

    public Encoding $encoding = Encoding::Utf8;

    public bool $ansi = true;

    /** CTerm (SyncTERM and friends): wraps immediately, honours iCE colours and font selection. */
    public bool $cterm = false;

    /** Bright backgrounds are available (aixterm 100-107 or CTerm ?33h). */
    public bool $iceColors = true;

    /** The caller's chosen colour mode; null means detect it. */
    public ?ColorMode $colorMode = null;

    /** COLORTERM, when the client sent it (SSH env). */
    public ?string $colorTerm = null;

    /** Set when a transport reported the window size, so probing it is unnecessary. */
    public bool $sizeReported = false;

    /** Set when the transport already knows the encoding (e.g. the web client says UTF-8). */
    public bool $encodingReported = false;

    /** Whether the terminal reports clicks and taps (SGR mouse); the web terminal does. */
    public bool $mouse = false;

    /** @var list<\Closure(int, int): void> */
    private array $resizeListeners = [];

    public function resize(int $cols, int $rows): void
    {
        if ($cols <= 0 || $rows <= 0) {
            return;
        }

        $changed = $cols !== $this->cols || $rows !== $this->rows;
        $this->cols = $cols;
        $this->rows = $rows;
        $this->sizeReported = true;

        if ($changed) {
            foreach ($this->resizeListeners as $listener) {
                $listener($this->cols, $this->rows);
            }
        }
    }

    /** @param \Closure(int, int): void $listener */
    public function onResize(\Closure $listener): void
    {
        $this->resizeListeners[] = $listener;
    }

    public function describe(): string
    {
        return sprintf('%s %dx%d %s%s', $this->type, $this->cols, $this->rows, $this->encoding->label(), $this->cterm ? ' CTerm' : '');
    }
}
