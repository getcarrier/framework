<?php

declare(strict_types=1);

namespace Carrier\Transport\Ssh;

use Amp\Socket\ServerSocket;
use Amp\Socket\Socket;
use Carrier\Config\ServersConfig;
use Carrier\Log\Logger;
use Carrier\Transport\Connection;
use Carrier\Transport\ConnectionLimiter;
use Carrier\Transport\ProxyProtocol;
use Carrier\Transport\ProxyProtocolException;
use Carrier\Transport\Server;

use function Amp\async;
use function Amp\Socket\listen;

final class SshServer implements Server
{
    private ?ServerSocket $server = null;

    /** @param \Closure(Connection): void $handler */
    public function __construct(
        private readonly string $address,
        private readonly \Closure $handler,
        private readonly Logger $logger,
        private readonly HostKeys $hostKeys,
        private readonly ServersConfig $config,
        private readonly ConnectionLimiter $limiter,
    ) {
    }

    public function name(): string
    {
        return 'ssh';
    }

    public function address(): string
    {
        return $this->address;
    }

    public function start(): void
    {
        $this->server = listen($this->address);

        foreach ($this->hostKeys->fingerprints() as $type => $fingerprint) {
            $this->logger->info('ssh host key {type} {fingerprint}', ['type' => $type, 'fingerprint' => $fingerprint]);
        }

        async(function (): void {
            while ($socket = $this->server?->accept()) {
                async($this->serve(...), $socket)->ignore();
            }
        })->ignore();
    }

    private function serve(Socket $socket): void
    {
        $address = $socket->getRemoteAddress()->toString();
        $leftover = '';

        if (in_array('ssh', $this->config->proxyProtocol, true)) {
            try {
                ['address' => $forwarded, 'leftover' => $leftover] = ProxyProtocol::read($socket);
                $address = $forwarded ?? $address;
            } catch (ProxyProtocolException $e) {
                $this->logger->warning('ssh {address}: {error}', ['address' => $address, 'error' => $e->getMessage()]);
                $socket->close();

                return;
            }
        }

        if (! $this->limiter->acquire($address)) {
            $this->logger->warning('ssh {address}: too many connections from this address', ['address' => $address]);
            $socket->close();

            return;
        }

        if (! $this->limiter->acquirePendingSsh()) {
            $this->limiter->release($address);
            $this->logger->warning('ssh {address}: too many unauthenticated connections, refused', ['address' => $address]);
            $socket->close();

            return;
        }

        try {
            new SshConnection(
                $socket,
                $this->hostKeys,
                $this->handler,
                $this->logger,
                $this->config,
                $this->limiter,
                $address,
                $leftover,
            )->run();
        } finally {
            $this->limiter->release($address);
        }
    }

    public function stop(): void
    {
        $this->server?->close();
        $this->server = null;
    }
}
