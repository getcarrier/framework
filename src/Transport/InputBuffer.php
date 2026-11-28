<?php

declare(strict_types=1);

namespace Carrier\Transport;

use Amp\Cancellation;
use Amp\DeferredFuture;

/**
 * Decouples a transport's reader loop from the session reading input.
 *
 * The buffer is bounded. A reader loop calls {@see waitForSpace()} after each push and stops reading
 * its socket while the session is behind, so a flood backs up in the caller's TCP connection
 * instead of in this process. Reads hand out at most {@see CHUNK} bytes, so one caller's input is
 * decoded in small steps and never holds the event loop.
 */
final class InputBuffer
{
    public const int CAPACITY = 65_536;

    public const int CHUNK = 4_096;

    private string $buffer = '';

    private bool $closed = false;

    private ?DeferredFuture $waiting = null;

    private ?DeferredFuture $space = null;

    /** @var (\Closure(int): void)|null */
    private ?\Closure $onConsumed = null;

    public function push(string $data): void
    {
        if ($this->closed || $data === '') {
            return;
        }

        $this->buffer .= $data;
        $this->wake();
    }

    public function size(): int
    {
        return strlen($this->buffer);
    }

    public function isFull(): bool
    {
        return strlen($this->buffer) >= self::CAPACITY;
    }

    /** Suspend the calling reader until the session has read the buffer below its capacity. */
    public function waitForSpace(?Cancellation $cancellation = null): void
    {
        while (! $this->closed && $this->isFull()) {
            $this->space ??= new DeferredFuture();
            $this->space->getFuture()->await($cancellation);
        }
    }

    /** Called with the number of bytes each time the session reads (SSH grants window credit here). */
    public function onConsumed(\Closure $callback): void
    {
        $this->onConsumed = $callback;
    }

    public function close(): void
    {
        $this->closed = true;
        $this->wake();
        $this->wakeSpace();
    }

    public function isClosed(): bool
    {
        return $this->closed;
    }

    public function read(?Cancellation $cancellation = null): ?string
    {
        while ($this->buffer === '') {
            if ($this->closed) {
                return null;
            }

            $this->waiting ??= new DeferredFuture();
            $this->waiting->getFuture()->await($cancellation);
        }

        $data = substr($this->buffer, 0, self::CHUNK);
        $this->buffer = (string) substr($this->buffer, strlen($data));

        if (! $this->isFull()) {
            $this->wakeSpace();
        }

        if ($this->onConsumed !== null) {
            ($this->onConsumed)(strlen($data));
        }

        return $data;
    }

    private function wake(): void
    {
        $waiting = $this->waiting;
        $this->waiting = null;

        if ($waiting !== null && ! $waiting->isComplete()) {
            $waiting->complete();
        }
    }

    private function wakeSpace(): void
    {
        $space = $this->space;
        $this->space = null;

        if ($space !== null && ! $space->isComplete()) {
            $space->complete();
        }
    }
}
