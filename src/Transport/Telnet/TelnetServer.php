<?php

declare(strict_types=1);

namespace Carrier\Transport\Telnet;

use Amp\Socket\ServerSocket;
use Amp\Socket\Socket;
use Carrier\Transport\Connection;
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
        $connection = new TelnetConnection($socket);

        try {
            $connection->open();
            ($this->handler)($connection);
        } catch (\Throwable $e) {
            $this->logger->error('telnet session failed: {error}', ['error' => $e, 'exception' => $e]);
        } finally {
            $connection->close();
        }
    }
}
