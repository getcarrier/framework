<?php

declare(strict_types=1);

use Carrier\Config\ServersConfig;

use function Tempest\env;

$address = static fn (string $key, string $default): ?string => ($value = env($key, $default)) === 'off' ? null : $value;

return new ServersConfig(
    telnet: $address('TELNET_ADDRESS', '0.0.0.0:2323'),
    ssh: $address('SSH_ADDRESS', '0.0.0.0:2222'),
    rlogin: $address('RLOGIN_ADDRESS', '0.0.0.0:2513'),
    web: $address('WEB_ADDRESS', '0.0.0.0:8080'),
    sshBanner: 'Welcome! Log in with your BBS handle and password, or as "new" to apply.',
    trustedProxies: array_values(array_filter(array_map(trim(...), explode(',', (string) env('WEB_TRUSTED_PROXIES', ''))))),
    maxConnectionsPerAddress: (int) env('MAX_CONNECTIONS_PER_ADDRESS', 8),
    proxyProtocol: array_values(array_filter(array_map(trim(...), explode(',', (string) env('PROXY_PROTOCOL', ''))))),
);
