<?php

declare(strict_types=1);

namespace Carrier\Transport\Web;

use Amp\Websocket\WebsocketClient;
use Carrier\Terminal\Encoding;
use Carrier\Transport\BufferedConnection;
use Carrier\Transport\ControlChannel;

use function Amp\async;

/**
 * A caller in the browser terminal. Binary frames carry keystrokes and screen output;
 * text frames carry JSON control messages: from the page {"type":"resize","cols":120,"rows":40}, to the
 * page {"type":"download","url":"/files/d/…"} and the other file transfer messages.
 */
final class WebSocketConnection extends BufferedConnection implements ControlChannel
{
    private bool $closed = false;

    public function __construct(private readonly WebsocketClient $client, string $remoteAddress, private readonly bool $secure = false)
    {
        parent::__construct($remoteAddress);
        $this->info->type = 'xterm.js';
        $this->info->mouse = true;
        $this->info->encoding = Encoding::Utf8;
        $this->info->encodingReported = true;
    }

    public function protocol(): string
    {
        return 'web';
    }

    public function isSecure(): bool
    {
        return $this->secure;
    }

    /** Read frames until the socket closes. Returns once the hello (or a timeout) arrived. */
    public function open(): void
    {
        $hello = new \Amp\DeferredFuture();

        async(function () use ($hello): void {
            try {
                while ($message = $this->client->receive()) {
                    $payload = $message->buffer();

                    if ($message->isBinary()) {
                        $this->input->push($payload);
                        $this->input->waitForSpace(); // stop receiving while the session is behind
                        continue;
                    }

                    $control = json_decode($payload, true);

                    if (is_array($control) && in_array($control['type'] ?? null, ['hello', 'resize'], true)) {
                        $this->info->resize((int) ($control['cols'] ?? 80), (int) ($control['rows'] ?? 24));

                        if (! $hello->isComplete()) {
                            $hello->complete();
                        }
                    }
                }
            } catch (\Throwable) {
                // closed
            } finally {
                $this->closed = true;
                $this->input->close();

                if (! $hello->isComplete()) {
                    $hello->complete();
                }
            }
        })->ignore();

        try {
            $hello->getFuture()->await(new \Amp\TimeoutCancellation(3));
        } catch (\Amp\CancelledException) {
            // fine, default size
        }
    }

    public function write(string $bytes): void
    {
        if ($this->closed) {
            return;
        }

        try {
            $this->client->sendBinary($bytes);
        } catch (\Throwable) {
            $this->closed = true;
            $this->input->close();
        }
    }

    public function control(array $message): void
    {
        if ($this->closed) {
            return;
        }

        try {
            $this->client->sendText(json_encode($message, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        } catch (\Throwable) {
            $this->closed = true;
            $this->input->close();
        }
    }

    public function close(): void
    {
        if (! $this->closed) {
            $this->closed = true;
            $this->input->close();
            $this->client->close();
        }
    }

    public function isClosed(): bool
    {
        return $this->closed || $this->client->isClosed();
    }
}
