<?php

declare(strict_types=1);

namespace Carrier\Session;

use Carrier\Acs\Acs;
use Carrier\Art\Mci;
use Carrier\Config\BbsConfig;
use Carrier\Events\SessionEnded;
use Carrier\Events\SessionStarted;
use Carrier\Events\UserLoggedOut;
use Carrier\Log\Logger;
use Carrier\Menu\MenuRunner;
use Carrier\Support\Pipeline;
use Carrier\Terminal\Disconnected;
use Carrier\Terminal\Terminal;
use Carrier\Theme\ThemeManager;
use Carrier\Transport\Connection;
use Tempest\Container\Container;
use Tempest\Container\Singleton;
use Tempest\EventBus\EventBus;

/**
 * Owns the nodes: hands each new connection a node number, runs its session,
 * and routes messages between nodes. Every session lives in this one process,
 * so who's online and node-to-node chat need no shared storage.
 */
#[Singleton]
final class NodeManager
{
    /** @var array<int, Session> */
    private array $sessions = [];

    public readonly float $startedAt;

    public function __construct(
        public readonly BbsConfig $config,
        public readonly Acs $acs,
        public readonly ThemeManager $themes,
        private readonly Container $container,
        private readonly EventBus $events,
        private readonly Logger $logger,
        private readonly Mci $mci,
    ) {
        $this->startedAt = microtime(true);
    }

    public function maxNodes(): int
    {
        return $this->config->nodes;
    }

    /** Serve one caller until they hang up. Called by every transport. */
    public function serve(Connection $connection): void
    {
        $node = $this->allocate();
        $terminal = new Terminal($connection);

        if ($node === null) {
            $terminal->writeln("\r\n|12All " . $this->maxNodes() . ' nodes are busy. |07Please call back later.|07');
            $this->logger->warning('Rejected {address}: all nodes busy', ['address' => $connection->remoteAddress()]);

            return;
        }

        $session = new Session($node, $terminal, $connection, $this);
        $this->sessions[$node] = $session;
        $terminal->mci = fn (string $code): ?string => $this->mci->resolve($code, $session);
        $terminal->idleTimeout = $this->config->idleTimeout;

        $this->logger->info('Node {node}: {protocol} connect from {address}', [
            'node' => $node, 'protocol' => $connection->protocol(), 'address' => $connection->remoteAddress(),
        ]);

        try {
            $this->events->dispatch(new SessionStarted($session));

            new Pipeline($this->container)->process(
                $session,
                $this->config->pipeline,
                fn (Session $session) => $this->container->get(MenuRunner::class)->run($session, $this->config->startMenu),
            );
        } catch (Disconnected $e) {
            $this->logger->info('Node {node}: {reason}', ['node' => $node, 'reason' => $session->disconnectReason ?? $e->getMessage()]);

            if (! $connection->isClosed()) {
                $terminal->writeln("\r\n\r\n|08" . $e->getMessage() . '|07');
            }
        } catch (\Throwable $e) {
            $this->logger->error('Node {node} crashed: {error}', ['node' => $node, 'error' => $e, 'exception' => $e]);

            if (! $connection->isClosed()) {
                $terminal->reset()->writeln("\r\n\r\n|12The system hit an error and has to drop your call. |07The sysop has been told.");
            }
        } finally {
            if ($session->user !== null) {
                try {
                    $session->recordTime();
                    $this->events->dispatch(new UserLoggedOut($session));
                } catch (\Throwable $e) {
                    $this->logger->error('Node {node}: saving user failed: {error}', ['node' => $node, 'error' => $e]);
                }
            }

            unset($this->sessions[$node]);
            $this->events->dispatch(new SessionEnded($session));
            $this->logger->info('Node {node}: disconnected after {minutes} min', ['node' => $node, 'minutes' => $session->minutesOnline()]);
        }
    }

    /** @return array<int, Session> node => session, in node order */
    public function sessions(): array
    {
        ksort($this->sessions);

        return $this->sessions;
    }

    /** @return list<Session> sessions with a logged-in user */
    public function online(): array
    {
        return array_values(array_filter($this->sessions(), static fn (Session $s) => $s->user !== null));
    }

    public function node(int $node): ?Session
    {
        return $this->sessions[$node] ?? null;
    }

    public function findUser(int $userId): ?Session
    {
        foreach ($this->sessions as $session) {
            if ($session->user?->key() === $userId) {
                return $session;
            }
        }

        return null;
    }

    public function send(int $node, NodeMessage $message): bool
    {
        $session = $this->sessions[$node] ?? null;

        if ($session === null || $session->user === null) {
            return false;
        }

        $session->notify($message);

        return true;
    }

    /** Send to every logged-in caller except $except. */
    public function broadcast(NodeMessage $message, ?Session $except = null): int
    {
        $sent = 0;

        foreach ($this->online() as $session) {
            if ($session !== $except) {
                $session->notify($message);
                $sent++;
            }
        }

        return $sent;
    }

    /** Tell everyone and hang up: used on shutdown. */
    public function shutdown(string $reason = 'The system is going down. Call back soon!'): void
    {
        foreach ($this->sessions as $session) {
            try {
                $session->terminal->writeln("\r\n\r\n|15*** |12" . $reason . ' |15***|07');
            } catch (\Throwable) {
                // already gone
            }

            $session->disconnect($reason);
        }
    }

    public function uptime(): int
    {
        return (int) (microtime(true) - $this->startedAt);
    }

    private function allocate(): ?int
    {
        for ($node = 1; $node <= $this->maxNodes(); $node++) {
            if (! isset($this->sessions[$node])) {
                return $node;
            }
        }

        return null;
    }
}
