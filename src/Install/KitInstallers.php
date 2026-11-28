<?php

declare(strict_types=1);

namespace Carrier\Install;

use Tempest\Console\Console;
use Tempest\Core\Installer;

/**
 * The bundled kits as Tempest installers, so `php carrier install` lists them next to any
 * installer a package adds with #[Installer].
 */
final readonly class KitInstallers
{
    public function __construct(private KitInstaller $installer, private Console $console)
    {
    }

    #[Installer('board')]
    public function board(bool $force = false): void
    {
        $this->run(Kit::Board, $force);
    }

    #[Installer('web')]
    public function web(bool $force = false): void
    {
        $this->run(Kit::Web, $force);
    }

    #[Installer('games')]
    public function games(bool $force = false): void
    {
        $this->run(Kit::Games, $force);
    }

    #[Installer('amber')]
    public function amber(bool $force = false): void
    {
        $this->run(Kit::Amber, $force);
    }

    private function run(Kit $kit, bool $force): void
    {
        foreach ($kit->requires() as $required) {
            if (! $this->installer->isInstalled($required)) {
                $this->run($required, $force);
            }
        }

        $result = $this->installer->install($kit, $force);
        $count = count($result['created']) + count($result['replaced']);

        $this->console->success(sprintf('Installed the %s kit: %d %s', $kit->value, $count, $count === 1 ? 'file' : 'files'));

        if ($result['replaced'] !== []) {
            $this->console->writeln('Replaced ' . count($result['replaced']) . ' existing files.');
        }

        if ($result['kept'] !== []) {
            $kept = $result['kept'];
            $more = count($kept) > 3 ? sprintf(' and %d more', count($kept) - 3) : '';
            $this->console->writeln(sprintf('%d %s already exist and were kept (%s%s). Use --force to replace them.', count($kept), count($kept) === 1 ? 'file' : 'files', implode(', ', array_slice($kept, 0, 3)), $more));
        }
    }
}
