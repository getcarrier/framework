<?php

declare(strict_types=1);

namespace Carrier\Console\Commands;

use Carrier\Install\Kit;
use Carrier\Install\KitInstaller;
use Tempest\Console\ConsoleArgument;
use Tempest\Console\ConsoleCommand;
use Tempest\Console\ExitCode;
use Tempest\Console\HasConsole;
use Tempest\Container\Container;
use Tempest\Core\InstallerConfig;
use Tempest\Core\InstallerDefinition;

use function Tempest\root_path;

/**
 * Runs an installer: one of the bundled kits, or one a package declares with #[Installer].
 * It takes over the name of Tempest's own `install` command (Carrier's commands are discovered
 * after Tempest's) and leaves Tempest's installers out of the list.
 */
final class InstallCommand
{
    use HasConsole;

    public function __construct(
        private readonly InstallerConfig $installers,
        private readonly KitInstaller $kits,
        private readonly Container $container,
    ) {
    }

    #[ConsoleCommand(
        'install',
        description: 'Copy a kit (board, web, games, amber) or a package installer into the project',
    )]
    public function __invoke(
        #[ConsoleArgument(description: 'The installer to run; omit it to list them')]
        ?string $name = null,
        #[ConsoleArgument(description: 'Replace files that already exist')]
        bool $force = false,
    ): ExitCode {
        if ($this->isMonorepo()) {
            $this->error('This is the Carrier monorepo: every kit already runs from packages/framework/kits. Install kits in a board project.');

            return ExitCode::ERROR;
        }

        $available = $this->available();

        if ($name === null) {
            $this->writeln('<strong>Installers</strong>');

            foreach ($available as $key => $definition) {
                $kit = Kit::tryFrom($key);
                $state = $kit !== null && $this->kits->isInstalled($kit) ? ' <em>(installed)</em>' : '';
                $this->writeln(rtrim(sprintf('  %-8s %s%s', $key, $kit?->description() ?? '', $state)));
            }

            $this->writeln();
            $this->writeln('Run <code>php carrier install NAME</code>; add <code>--force</code> to replace existing files.');

            return ExitCode::SUCCESS;
        }

        $definition = $available[$name] ?? null;

        if ($definition === null) {
            $this->error("No installer named {$name}. Choose one of: " . implode(', ', array_keys($available)) . '.');

            return ExitCode::INVALID;
        }

        $handler = $definition->handler;
        $arguments = $handler->getParameter('force') !== null ? ['force' => $force] : [];
        $handler->invokeArgs($this->container->get($handler->getDeclaringClass()->getName()), $arguments);

        return ExitCode::SUCCESS;
    }

    /** @return array<string, InstallerDefinition> keyed by the name callers type */
    private function available(): array
    {
        $available = [];

        foreach ($this->installers->installers as $definition) {
            if (str_starts_with($definition->handler->getDeclaringClass()->getName(), 'Tempest\\')) {
                continue;
            }

            $available[strtolower($definition->name)] = $definition;
        }

        $order = array_flip(array_map(static fn (Kit $kit) => $kit->value, Kit::cases()));
        uksort($available, static fn (string $a, string $b) => [$order[$a] ?? PHP_INT_MAX, $a] <=> [$order[$b] ?? PHP_INT_MAX, $b]);

        return $available;
    }

    private function isMonorepo(): bool
    {
        $composer = json_decode((string) @file_get_contents(root_path('composer.json')), true);

        return ($composer['name'] ?? null) === 'carrier/monorepo';
    }
}
