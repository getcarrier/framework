<?php

declare(strict_types=1);

namespace Carrier\Session;

use Carrier\Config\BbsConfig;
use Carrier\Config\ServersConfig;
use Carrier\Log\Logger;
use Carrier\Transport\ConnectionLimiter;
use Carrier\Transport\Rlogin\RloginServer;
use Carrier\Transport\Server;
use Carrier\Transport\Ssh\HostKeys;
use Carrier\Transport\Ssh\SshServer;
use Carrier\Transport\Telnet\TelnetServer;
use Carrier\Transport\Web\WebServer;
use Carrier\Web\WebRoutes;
use Tempest\Container\Container;

use function Amp\trapSignal;

/**
 * Starts the listeners in ServersConfig and runs until SIGINT/SIGTERM.
 */
final class ServerManager
{
    /** @var list<Server> */
    private array $servers = [];

    public function __construct(
        private readonly ServersConfig $serversConfig,
        private readonly BbsConfig $config,
        private readonly NodeManager $nodes,
        private readonly Container $container,
        private readonly WebRoutes $routes,
        private readonly Logger $logger,
        private readonly ConnectionLimiter $limiter,
    ) {
    }

    /**
     * @param array<string, string|false> $overrides listener name => address (false disables)
     * @return list<Server>
     */
    public function build(array $overrides = []): array
    {
        $handler = $this->nodes->serve(...);
        $address = fn (string $name, ?string $configured): ?string => array_key_exists($name, $overrides)
            ? ($overrides[$name] === false ? null : $overrides[$name])
            : $configured;

        $this->servers = array_values(array_filter([
            ($a = $address('telnet', $this->serversConfig->telnet)) ? new TelnetServer($a, $handler, $this->logger, $this->limiter, in_array('telnet', $this->serversConfig->proxyProtocol, true)) : null,
            ($a = $address('ssh', $this->serversConfig->ssh)) ? new SshServer($a, $handler, $this->logger, HostKeys::load($this->config->storage('keys')), $this->serversConfig, $this->limiter) : null,
            ($a = $address('rlogin', $this->serversConfig->rlogin)) ? new RloginServer($a, $handler, $this->logger, $this->limiter, in_array('rlogin', $this->serversConfig->proxyProtocol, true)) : null,
            ($a = $address('web', $this->serversConfig->web)) ? new WebServer($a, $handler, $this->logger, $this->config, $this->serversConfig, $this->routes, $this->container, $this->limiter) : null,
        ]));

        return $this->servers;
    }

    /** Start every listener and block until a shutdown signal. */
    public function run(array $overrides = []): void
    {
        foreach ($this->build($overrides) as $server) {
            $server->start();
            $this->logger->notice('{name} listening on {address}', ['name' => $server->name(), 'address' => $server->address()]);
        }

        $signal = trapSignal([\SIGINT, \SIGTERM]);
        $this->logger->notice('Caught signal {signal}, shutting down', ['signal' => $signal]);
        $this->stop();
    }

    public function stop(): void
    {
        foreach ($this->servers as $server) {
            $server->stop();
        }

        $this->nodes->shutdown();
    }
}
