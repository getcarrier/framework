<?php

declare(strict_types=1);

namespace Carrier\Config;

/**
 * Listeners. All of them feed the same node manager, so callers on different transports
 * share one board. Set an address to null to disable that listener.
 */
final class ServersConfig
{
    /**
     * @param list<string> $sshGuestUsers SSH usernames let in without a password, to apply or log in at the matrix
     * @param list<string> $trustedProxies addresses or CIDR ranges of reverse proxies in front of the web listener;
     *                                     only requests from these may set X-Forwarded-For and X-Forwarded-Proto
     * @param int $maxConnectionsPerAddress open connections one address may hold across all transports (0 = no limit)
     * @param int $maxPendingSsh SSH connections that may be mid-handshake or unauthenticated at once (0 = no limit)
     * @param int $sshLoginGrace seconds an SSH client has from connecting to finishing authentication
     * @param list<string> $proxyProtocol listeners ('telnet', 'ssh', 'rlogin') behind a TCP proxy that sends the PROXY
     *                                    protocol header; on these the header is required and gives the caller's address
     */
    public function __construct(
        public ?string $telnet = '0.0.0.0:2323',
        public ?string $ssh = '0.0.0.0:2222',
        public ?string $rlogin = '0.0.0.0:2513',
        public ?string $web = '0.0.0.0:8080',
        public array $sshGuestUsers = ['new', 'guest', 'bbs'],
        public string $sshBanner = '',
        public array $trustedProxies = [],
        public int $maxConnectionsPerAddress = 8,
        public int $maxPendingSsh = 32,
        public int $sshLoginGrace = 60,
        public array $proxyProtocol = [],
    ) {
    }
}
