<?php

declare(strict_types=1);

namespace Carrier\Transport\Rlogin;

use Amp\Socket\ServerSocket;
use Amp\Socket\Socket;
use Carrier\Transport\Connection;
use Carrier\Transport\ConnectionLimiter;
use Carrier\Transport\Server;
use Carrier\Log\Logger;

use function Amp\async;
use function Amp\Socket\listen;

/**
 * RLogin (RFC 1282). BBS convention (Synchronet, SyncTERM): the client-user field carries
 * the password and the server-user field the handle, so callers can log in automatically.
 */
final class RloginServer implements Server
{
    private ?ServerSocket $server = null;

    /** @param \Closure(Connection): void $handler */
    public function __construct(
        private readonly string $address,
        private readonly \Closure $handler,
        private readonly Logger $logger,
        private readonly ConnectionLimiter $limiter,
    ) {
    }

    public function name(): string
    {
        return 'rlogin';
    }

    public function address(): string
    {
        return $this->address;
    }

    public function start(): void
    {
        $this->server = listen($this->address);

        async(function (): void {
            while ($socket = $this->server?->accept()) {
                async($this->serve(...), $socket)->ignore();
            }
        })->ignore();
    }

    public function stop(): void
    {
        $this->server?->close();
        $this->server = null;
    }

    private function serve(Socket $socket): void
    {
        $address = $socket->getRemoteAddress()->toString();

        if (! $this->limiter->acquire($address)) {
            $this->logger->warning('rlogin {address}: too many connections from this address', ['address' => $address]);
            $socket->close();

            return;
        }

        try {
            $connection = RloginConnection::handshake($socket);
            ($this->handler)($connection);
        } catch (\Throwable $e) {
            $this->logger->warning('rlogin session ended: {error}', ['error' => $e]);
        } finally {
            $socket->close();
            $this->limiter->release($address);
        }
    }
}
