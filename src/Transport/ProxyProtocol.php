<?php

declare(strict_types=1);

namespace Carrier\Transport;

use Amp\Socket\Socket;
use Amp\TimeoutCancellation;

/**
 * Reads the PROXY protocol header (v1 text or v2 binary) a TCP proxy puts in front of a connection,
 * so the board sees the caller's address instead of the proxy's. HAProxy, nginx's stream module and
 * Fly.io's `proxy_proto` handler send it.
 *
 * A listener that expects the header requires it: a connection without one is refused. Enable it only
 * on listeners that are reachable through the proxy alone, or anyone could claim any address.
 */
final class ProxyProtocol
{
    private const string V2_SIGNATURE = "\r\n\r\n\x00\r\nQUIT\n";

    /** The longest a v1 header can be, CRLF included. */
    private const int V1_MAX = 107;

    /**
     * Read the header from $socket.
     *
     * @return array{address: ?string, leftover: string} the caller's "host:port" ("[v6]:port"), or null
     *         when the proxy sent no address (UNKNOWN, LOCAL); and any bytes read past the header
     *
     * @throws ProxyProtocolException when the header is missing, malformed or late
     */
    public static function read(Socket $socket, float $timeout = 5.0): array
    {
        $buffer = '';
        $deadline = new TimeoutCancellation($timeout);

        while (true) {
            $parsed = self::parse($buffer);

            if ($parsed !== null) {
                return ['address' => $parsed['address'], 'leftover' => (string) substr($buffer, $parsed['length'])];
            }

            try {
                $chunk = $socket->read($deadline);
            } catch (\Amp\CancelledException) {
                throw new ProxyProtocolException('No PROXY header in time');
            }

            if ($chunk === null) {
                throw new ProxyProtocolException('Connection closed before the PROXY header');
            }

            $buffer .= $chunk;
        }
    }

    /**
     * Parse a header at the start of $buffer.
     *
     * @return array{address: ?string, length: int}|null null when more bytes are needed
     *
     * @throws ProxyProtocolException when $buffer can't start with a valid header
     */
    public static function parse(string $buffer): ?array
    {
        if ($buffer === '') {
            return null;
        }

        if (str_starts_with(self::V2_SIGNATURE, substr($buffer, 0, 12)) && $buffer[0] === "\r") {
            return self::parseV2($buffer);
        }

        if (str_starts_with('PROXY ', substr($buffer, 0, 6))) {
            return self::parseV1($buffer);
        }

        throw new ProxyProtocolException('Expected a PROXY header');
    }

    /** @return array{address: ?string, length: int}|null */
    private static function parseV1(string $buffer): ?array
    {
        $end = strpos($buffer, "\r\n");

        if ($end === false) {
            if (strlen($buffer) >= self::V1_MAX) {
                throw new ProxyProtocolException('PROXY v1 header too long');
            }

            return null;
        }

        $parts = explode(' ', substr($buffer, 0, $end));
        $length = $end + 2;

        if (($parts[1] ?? '') === 'UNKNOWN') {
            return ['address' => null, 'length' => $length];
        }

        if (count($parts) !== 6 || ! in_array($parts[1], ['TCP4', 'TCP6'], true)) {
            throw new ProxyProtocolException('Malformed PROXY v1 header');
        }

        [, $family, $source, , $port] = $parts;
        $valid = filter_var($source, FILTER_VALIDATE_IP, $family === 'TCP4' ? FILTER_FLAG_IPV4 : FILTER_FLAG_IPV6);

        if ($valid === false || ! ctype_digit($port) || (int) $port > 65535) {
            throw new ProxyProtocolException('Malformed PROXY v1 address');
        }

        return ['address' => self::format($source, (int) $port), 'length' => $length];
    }

    /** @return array{address: ?string, length: int}|null */
    private static function parseV2(string $buffer): ?array
    {
        if (strlen($buffer) < 16) {
            return null;
        }

        if (! str_starts_with($buffer, self::V2_SIGNATURE)) {
            throw new ProxyProtocolException('Malformed PROXY v2 signature');
        }

        $versionCommand = ord($buffer[12]);
        $family = ord($buffer[13]);
        $payload = unpack('n', substr($buffer, 14, 2))[1];
        $length = 16 + $payload;

        if ($versionCommand >> 4 !== 2) {
            throw new ProxyProtocolException('Unsupported PROXY version');
        }

        if (strlen($buffer) < $length) {
            return null;
        }

        // LOCAL (health checks from the proxy itself) carries no caller.
        if (($versionCommand & 0x0F) === 0x0) {
            return ['address' => null, 'length' => $length];
        }

        $data = substr($buffer, 16, $payload);

        return match ($family >> 4) {
            0x1 => strlen($data) >= 12
                ? ['address' => self::format((string) inet_ntop(substr($data, 0, 4)), unpack('n', substr($data, 8, 2))[1]), 'length' => $length]
                : throw new ProxyProtocolException('Short PROXY v2 IPv4 address'),
            0x2 => strlen($data) >= 36
                ? ['address' => self::format((string) inet_ntop(substr($data, 0, 16)), unpack('n', substr($data, 32, 2))[1]), 'length' => $length]
                : throw new ProxyProtocolException('Short PROXY v2 IPv6 address'),
            default => ['address' => null, 'length' => $length],
        };
    }

    private static function format(string $host, int $port): string
    {
        return str_contains($host, ':') ? "[{$host}]:{$port}" : "{$host}:{$port}";
    }
}
