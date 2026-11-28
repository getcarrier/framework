<?php

declare(strict_types=1);

namespace Carrier\Console\Commands;

use Carrier\Config\BbsConfig;
use Carrier\Transport\Ssh\HostKeys;
use Tempest\Console\ConsoleCommand;
use Tempest\Console\HasConsole;

final class SshCommand
{
    use HasConsole;

    public function __construct(private readonly BbsConfig $config)
    {
    }

    #[ConsoleCommand(
        'ssh:keygen',
        description: 'Generate SSH host keys (ed25519 and RSA) and show their fingerprints',
    )]
    public function keygen(bool $force = false): void
    {
        $dir = $this->config->storage('keys');

        if ($force || ! is_file("{$dir}/ssh_host_ed25519")) {
            HostKeys::generate($dir);
            $this->success("Generated host keys in {$dir}");
        }

        foreach (HostKeys::load($dir)->fingerprints() as $type => $fingerprint) {
            $this->keyValue($type, $fingerprint);
        }
    }
}
