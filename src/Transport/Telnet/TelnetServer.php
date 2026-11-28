<?php

declare(strict_types=1);

namespace Carrier\Transport\Telnet;

use Amp\Socket\ServerSocket;
use Amp\Socket\Socket;
use Carrier\Transport\Connection;
use Carrier\Transport\ConnectionLimiter;
use Carrier\Transport\ProxyProtocol;
use Carrier\Transport\ProxyProtocolException;
use Carrier\Transport\Server;
use Carrier\Log\Logger;

use function Amp\async;
use function Amp\Socket\listen;

final class TelnetServer implements Server
{
    private ?ServerSocket $server = null;

    /** @param \Closure(Connection): void $handler */
    public function __construct(
        private readonly string $address,
        private readonly \Closure $handler,
        private readonly Logger $logger,
        private readonly ConnectionLimiter $limiter,
        private readonly bool $proxyProtocol = false,
    ) {
    }

    public function name(): string
    {
        return 'telnet';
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
        $leftover = '';

        if ($this->proxyProtocol) {
            try {
                ['address' => $forwarded, 'leftover' => $leftover] = ProxyProtocol::read($socket);
                $address = $forwarded ?? $address;
            } catch (ProxyProtocolException $e) {
                $this->logger->warning('telnet {address}: {error}', ['address' => $address, 'error' => $e->getMessage()]);
                $socket->close();

                return;
            }
        }

        if (! $this->limiter->acquire($address)) {
            $this->logger->warning('telnet {address}: too many connections from this address', ['address' => $address]);
            try {
                $socket->write("\r\nToo many connections from your address. Hang up one and call again.\r\n");
            } catch (\Throwable) {
            }

            $socket->close();

            return;
        }

        $connection = new TelnetConnection($socket, $address, $leftover);

        try {
            $connection->open();
            ($this->handler)($connection);
        } catch (\Throwable $e) {
            $this->logger->error('telnet session failed: {error}', ['error' => $e, 'exception' => $e]);
        } finally {
            $connection->close();
            $this->limiter->release($address);
        }
    }
}
