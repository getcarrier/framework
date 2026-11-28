<?php

declare(strict_types=1);

namespace Carrier\Transport;

use Amp\Cancellation;
use Amp\DeferredFuture;

/**
 * Decouples a transport's reader loop from the session reading input.
 */
final class InputBuffer
{
    private string $buffer = '';

    private bool $closed = false;

    private ?DeferredFuture $waiting = null;

    public function push(string $data): void
    {
        if ($this->closed || $data === '') {
            return;
        }

        $this->buffer .= $data;
        $this->wake();
    }

    public function close(): void
    {
        $this->closed = true;
        $this->wake();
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

        $data = $this->buffer;
        $this->buffer = '';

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
}
