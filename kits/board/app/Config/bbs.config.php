<?php

declare(strict_types=1);

use App\Support\ShowConnectArt;
use Carrier\Config\BbsConfig;
use Carrier\Config\SecurityLevel;
use Carrier\Session\Middleware\BlockAddresses;
use Carrier\Session\Middleware\DetectTerminal;

use function Tempest\env;

return new BbsConfig(
    name: env('BBS_NAME', 'The Neon Basement'),
    sysop: env('BBS_SYSOP', 'Sysop'),
    location: env('BBS_LOCATION', 'Somewhere on the net'),
    tagline: env('BBS_TAGLINE', 'Est. 1994. Still online.'),
    hostname: env('BBS_HOSTNAME', 'localhost'),
    nodes: (int) env('BBS_NODES', 16),
    pipeline: [BlockAddresses::class, DetectTerminal::class, ShowConnectArt::class],
    theme: env('BBS_THEME', 'default'),
    levels: [
        0 => new SecurityLevel('Locked out', 5),
        10 => new SecurityLevel('Guest', 30),
        20 => new SecurityLevel('Caller', 90),
        50 => new SecurityLevel('Regular', 180),
        100 => new SecurityLevel('Elite', 0),
        200 => new SecurityLevel('Co-Sysop', 0),
        255 => new SecurityLevel('Sysop', 0),
    ],
);
