<?php

declare(strict_types=1);

namespace Carrier\Console\Commands;

use Carrier\Art\Mci;
use Carrier\Carrier;
use Carrier\Config\BbsConfig;
use Carrier\Config\ServersConfig;
use Carrier\Door\DoorManager;
use Carrier\Menu\MenuRegistry;
use Tempest\Console\ConsoleCommand;
use Tempest\Console\HasConsole;

final class AboutCommand
{
    use HasConsole;

    public function __construct(
        private readonly BbsConfig $config,
        private readonly ServersConfig $servers,
        private readonly MenuRegistry $menus,
        private readonly DoorManager $doors,
        private readonly Mci $mci,
    ) {
    }

    #[ConsoleCommand('about', description: 'Show the board configuration')]
    public function __invoke(): void
    {
        $this->header($this->config->name);

        foreach ([
            'Sysop' => $this->config->sysop,
            'Framework' => 'Carrier ' . Carrier::VERSION . ' on PHP ' . PHP_VERSION,
            'Nodes' => (string) $this->config->nodes,
            'Theme' => $this->config->theme,
            'Start menu' => $this->config->startMenu,
            'Menus' => (string) count($this->menus->all()),
            'Doors' => implode(', ', array_keys($this->doors->all())) ?: 'none',
            'Display codes' => implode(' ', $this->mci->codes()),
            'Telnet' => $this->servers->telnet ?? 'off',
            'SSH' => $this->servers->ssh ?? 'off',
            'RLogin' => $this->servers->rlogin ?? 'off',
            'Web' => $this->servers->web ?? 'off',
        ] as $key => $value) {
            $this->keyValue($key, $value);
        }
    }
}
