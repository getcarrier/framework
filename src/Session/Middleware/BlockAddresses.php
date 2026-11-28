<?php

declare(strict_types=1);

namespace Carrier\Session\Middleware;

use Carrier\Session\Session;

/** Refuse callers whose address matches BbsConfig::$blockedAddresses (exact, prefix* or CIDR). */
final class BlockAddresses
{
    public function handle(Session $session, \Closure $next): mixed
    {
        $address = $session->connection->remoteAddress();
        $ip = preg_replace('/:\d+$/', '', trim($address, '[]'));
        $ip = trim((string) $ip, '[]');

        foreach ($session->config->blockedAddresses as $rule) {
            if ($this->matches((string) $ip, (string) $rule)) {
                $session->terminal->writeln("\r\n|12Access denied.|07");

                return null;
            }
        }

        return $next($session);
    }

    private function matches(string $ip, string $rule): bool
    {
        if (str_ends_with($rule, '*')) {
            return str_starts_with($ip, rtrim($rule, '*'));
        }

        if (str_contains($rule, '/') && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            [$subnet, $bits] = explode('/', $rule, 2);
            $mask = -1 << (32 - (int) $bits);

            return (ip2long($ip) & $mask) === (ip2long($subnet) & $mask);
        }

        return $ip === $rule;
    }
}
