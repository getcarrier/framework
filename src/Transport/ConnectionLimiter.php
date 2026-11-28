<?php

declare(strict_types=1);

namespace Carrier\Transport;

use Carrier\Config\ServersConfig;
use Tempest\Container\Singleton;

/**
 * Caps what one address, and the SSH handshake stage as a whole, can hold open, so a single client
 * can't exhaust the process by opening connections. Limits come from {@see ServersConfig}.
 */
#[Singleton]
final class ConnectionLimiter
{
    /** @var array<string, int> host => open connections */
    private array $open = [];

    private int $pendingSsh = 0;

    public function __construct(private readonly ServersConfig $config)
    {
    }

    /** Count a new connection from $address. False when that address already holds its limit. */
    public function acquire(string $address): bool
    {
        $host = Address::host($address);
        $limit = $this->config->maxConnectionsPerAddress;

        if ($limit > 0 && ($this->open[$host] ?? 0) >= $limit) {
            return false;
        }

        $this->open[$host] = ($this->open[$host] ?? 0) + 1;

        return true;
    }

    public function release(string $address): void
    {
        $host = Address::host($address);

        if (! isset($this->open[$host])) {
            return;
        }

        if (--$this->open[$host] <= 0) {
            unset($this->open[$host]);
        }
    }

    public function openFrom(string $address): int
    {
        return $this->open[Address::host($address)] ?? 0;
    }

    /** Count an SSH connection that has not authenticated yet. False when too many are pending. */
    public function acquirePendingSsh(): bool
    {
        $limit = $this->config->maxPendingSsh;

        if ($limit > 0 && $this->pendingSsh >= $limit) {
            return false;
        }

        $this->pendingSsh++;

        return true;
    }

    public function releasePendingSsh(): void
    {
        $this->pendingSsh = max(0, $this->pendingSsh - 1);
    }
}
