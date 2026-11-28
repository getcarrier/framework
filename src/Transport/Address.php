<?php

declare(strict_types=1);

namespace Carrier\Transport;

/**
 * Helpers for the caller addresses transports report: "203.0.113.7:51234", "[2001:db8::1]:51234",
 * or a bare host.
 */
final class Address
{
    /** The host part, without the port or IPv6 brackets. */
    public static function host(string $address): string
    {
        $address = trim($address);

        if (preg_match('/^\[([^\]]+)\](?::\d+)?$/', $address, $m)) {
            return $m[1];
        }

        // One colon means host:port; more than one is a bare IPv6 address.
        if (substr_count($address, ':') === 1) {
            return explode(':', $address, 2)[0];
        }

        return $address;
    }

    /**
     * Whether a host matches a rule: an exact address, a prefix ending in "*" ("10.0.*"), or a CIDR
     * range in IPv4 or IPv6 ("10.0.0.0/8", "2001:db8::/32").
     */
    public static function matches(string $host, string $rule): bool
    {
        $host = self::host($host);
        $rule = trim($rule);

        if ($rule === '') {
            return false;
        }

        if (str_ends_with($rule, '*')) {
            return str_starts_with($host, rtrim($rule, '*'));
        }

        if (! str_contains($rule, '/')) {
            return self::normalize($host) === self::normalize($rule);
        }

        [$subnet, $bits] = explode('/', $rule, 2);
        $hostBytes = @inet_pton($host);
        $subnetBytes = @inet_pton($subnet);

        if ($hostBytes === false || $subnetBytes === false || strlen($hostBytes) !== strlen($subnetBytes) || ! ctype_digit($bits)) {
            return false;
        }

        $bits = (int) $bits;

        if ($bits > strlen($hostBytes) * 8) {
            return false;
        }

        $whole = intdiv($bits, 8);

        if (substr($hostBytes, 0, $whole) !== substr($subnetBytes, 0, $whole)) {
            return false;
        }

        $rest = $bits % 8;

        if ($rest === 0) {
            return true;
        }

        $mask = (0xFF << (8 - $rest)) & 0xFF;

        return (ord($hostBytes[$whole]) & $mask) === (ord($subnetBytes[$whole]) & $mask);
    }

    /** @param list<string> $rules */
    public static function matchesAny(string $host, array $rules): bool
    {
        foreach ($rules as $rule) {
            if (self::matches($host, (string) $rule)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The caller behind a chain of proxies: the right-most X-Forwarded-For entry that is not itself a
     * trusted proxy. Entries further left were written by the caller and can't be believed. Falls back
     * to the connecting peer when the header is missing or empty.
     *
     * @param list<string> $trustedProxies
     */
    public static function forwardedClient(string $peer, ?string $forwardedFor, array $trustedProxies): string
    {
        $hops = array_values(array_filter(array_map(trim(...), explode(',', (string) $forwardedFor)), static fn (string $hop) => $hop !== ''));

        for ($i = count($hops) - 1; $i >= 0; $i--) {
            if (! self::matchesAny($hops[$i], $trustedProxies)) {
                return $hops[$i];
            }
        }

        return $hops[0] ?? $peer;
    }

    private static function normalize(string $host): string
    {
        $bytes = @inet_pton($host);

        return $bytes === false ? strtolower($host) : (string) inet_ntop($bytes);
    }
}
