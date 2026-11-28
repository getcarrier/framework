<?php

declare(strict_types=1);

namespace Carrier\Session\Middleware;

use Carrier\Session\Session;
use Carrier\Transport\Address;

/** Refuse callers whose address matches BbsConfig::$blockedAddresses (exact, prefix*, or an IPv4 or IPv6 CIDR range). */
final class BlockAddresses
{
    public function handle(Session $session, \Closure $next): mixed
    {
        $blocked = Address::matchesAny(
            $session->connection->remoteAddress(),
            array_map(strval(...), $session->config->blockedAddresses),
        );

        if ($blocked) {
            $session->terminal->writeln("\r\n|12Access denied.|07");

            return null;
        }

        return $next($session);
    }
}
