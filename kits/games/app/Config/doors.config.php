<?php

declare(strict_types=1);

use Carrier\Door\DoorDefinition;
use Carrier\Door\DoorsConfig;

use function Tempest\root_path;

/*
| External doors. Native PHP doors are modules marked #[Door] and need no entry here.
*/
return new DoorsConfig([
    new DoorDefinition(
        name: 'fortune',
        title: 'The Oracle (external door)',
        description: 'A separate program reading DOOR32.SYS over stdio.',
        command: [PHP_BINARY, root_path('doors/fortune/fortune.php'), '{dropFile}'],
        cwd: root_path('doors/fortune'),
        dropFile: 'door32',
        encoding: 'utf8',
        maxNodes: 4,
        order: 90,
    ),

    // A DOS door under DOSEMU with a FOSSIL driver on a virtual COM port:
    //
    // new DoorDefinition(
    //     name: 'lord',
    //     title: 'Legend of the Red Dragon',
    //     command: ['/usr/bin/dosemu', '-quiet', '-f', '/opt/doors/dosemu.conf', 'D:\\LORD\\START.BAT {node}'],
    //     dropFile: 'door',
    //     maxNodes: 4,
    //     acs: 'SL20',
    // ),
]);
