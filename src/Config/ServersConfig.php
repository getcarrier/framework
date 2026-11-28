<?php

declare(strict_types=1);

namespace Carrier\Config;

/**
 * Listeners. All of them feed the same node manager, so callers on different transports
 * share one board. Set an address to null to disable that listener.
 */
final class ServersConfig
{
    /** @param list<string> $sshGuestUsers SSH usernames let in without a password, to apply or log in at the matrix */
    public function __construct(
        public ?string $telnet = '0.0.0.0:2323',
        public ?string $ssh = '0.0.0.0:2222',
        public ?string $rlogin = '0.0.0.0:2513',
        public ?string $web = '0.0.0.0:8080',
        public array $sshGuestUsers = ['new', 'guest', 'bbs'],
        public string $sshBanner = '',
    ) {
    }
}
