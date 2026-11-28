<?php

declare(strict_types=1);

namespace Carrier\Console\Commands;

use Carrier\Carrier;
use Carrier\Config\BbsConfig;
use Carrier\Log\Logger;
use Carrier\Session\ServerManager;
use Tempest\Console\ConsoleArgument;
use Tempest\Console\ConsoleCommand;
use Tempest\Console\HasConsole;

final class ServeCommand
{
    use HasConsole;

    public function __construct(
        private readonly ServerManager $servers,
        private readonly BbsConfig $config,
        private readonly Logger $logger,
    ) {
    }

    #[ConsoleCommand(
        'serve',
        description: 'Start the BBS: telnet, SSH, rlogin and web listeners',
    )]
    public function __invoke(
        #[ConsoleArgument(description: 'Telnet address, e.g. 0.0.0.0:2323, or "off"')] ?string $telnet = null,
        #[ConsoleArgument(description: 'SSH address, or "off"')] ?string $ssh = null,
        #[ConsoleArgument(description: 'RLogin address, or "off"')] ?string $rlogin = null,
        #[ConsoleArgument(description: 'HTTP/websocket address, or "off"')] ?string $web = null,
        #[ConsoleArgument(description: 'Log to the file only')] bool $quiet = false,
    ): void {
        $this->logger->console = ! $quiet;
        $overrides = [];

        foreach (['telnet' => $telnet, 'ssh' => $ssh, 'rlogin' => $rlogin, 'web' => $web] as $name => $value) {
            if ($value !== null) {
                $overrides[$name] = in_array(strtolower($value), ['off', 'no', 'false', '0'], true) ? false : $value;
            }
        }

        $this->writeln(sprintf('<strong>%s</strong> on Carrier %s · PHP %s · %d nodes', $this->config->name, Carrier::VERSION, PHP_VERSION, $this->config->nodes));
        $this->servers->run($overrides);
    }
}
