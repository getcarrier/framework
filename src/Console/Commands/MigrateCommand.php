<?php

declare(strict_types=1);

namespace Carrier\Console\Commands;

use Tempest\Console\ConsoleArgument;
use Tempest\Console\ConsoleCommand;
use Tempest\Console\HasConsole;
use Tempest\Container\Container;
use Tempest\Database\Config\SeederConfig;
use Tempest\Database\Migrations\MigrationManager;
use Tempest\Database\Migrations\MigrationMigrated;
use Tempest\Database\Migrations\TableDropped;
use Tempest\EventBus\EventBus;

final class MigrateCommand
{
    use HasConsole;

    public function __construct(
        private readonly MigrationManager $migrations,
        private readonly SeederConfig $seeders,
        private readonly Container $container,
        private readonly EventBus $events,
    ) {
    }

    #[ConsoleCommand('migrate', description: 'Run database migrations')]
    public function __invoke(
        #[ConsoleArgument(description: 'Drop every table first')] bool $fresh = false,
        #[ConsoleArgument(description: 'Run the seeders afterwards')] bool $seed = false,
    ): void {
        $this->events->listen(fn (MigrationMigrated $event) => $this->writeln("<em>Migrated</em> {$event->name}"));
        $this->events->listen(fn (TableDropped $event) => $this->writeln("<em>Dropped</em> {$event->name}"));

        if ($fresh) {
            $this->migrations->dropAll();
        }

        $this->migrations->up();

        if ($seed) {
            $this->seed();
        }
    }

    #[ConsoleCommand('db:seed', description: 'Run the database seeders')]
    public function seed(): void
    {
        foreach ($this->seeders->seeders as $seeder) {
            $this->container->get($seeder)->run(null);
            $this->writeln("<em>Seeded</em> {$seeder}");
        }
    }
}
