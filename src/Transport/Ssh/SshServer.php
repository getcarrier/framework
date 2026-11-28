<?php

declare(strict_types=1);

namespace Carrier\Transport\Ssh;

use Amp\Socket\ServerSocket;
use Amp\Socket\Socket;
use Carrier\Config\ServersConfig;
use Carrier\Log\Logger;
use Carrier\Transport\Connection;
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
                async(fn () => (new SshConnection($socket, $this->hostKeys, $this->handler, $this->logger, $this->config))->run())->ignore();
            }
        })->ignore();
    }

    public function stop(): void
    {
        $this->server?->close();
        $this->server = null;
    }
}
