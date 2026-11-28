<?php

declare(strict_types=1);

namespace Carrier\Console\Commands;

use Tempest\Console\ConsoleCommand;
use Tempest\Console\ExitCode;
use Tempest\Console\HasConsole;

use function Tempest\root_path;

final class MakeCommand
{
    use HasConsole;

    #[ConsoleCommand('make:module', description: 'Create a module in app/Modules')]
    public function module(string $name): ExitCode
    {
        $class = $this->className($name);

        return $this->create("app/Modules/{$class}.php", <<<PHP
            <?php

            declare(strict_types=1);

            namespace App\\Modules;

            use Carrier\\Menu\\Module;
            use Carrier\\Menu\\Next;
            use Carrier\\Session\\Session;
            use Carrier\\Terminal\\Terminal;

            final class {$class} extends Module
            {
                protected string \$activity = '{$class}';

                public function handle(Session \$session, Terminal \$terminal): ?Next
                {
                    \$this->header(\$terminal, \$session, '{$class}');
                    \$terminal->writeln('|07Hello, |15|UN|07!');
                    \$terminal->pause();

                    return null;
                }
            }

            PHP, "Add it to a menu in app/Menus.php: \$menu->option('X', '{$class}')->module(Modules\\{$class}::class);");
    }

    #[ConsoleCommand('make:door', description: 'Create a door game in app/Doors')]
    public function door(string $name): ExitCode
    {
        $class = $this->className($name);
        $key = strtolower($class);

        return $this->create("app/Doors/{$class}.php", <<<PHP
            <?php

            declare(strict_types=1);

            namespace App\\Doors;

            use Carrier\\Door\\Door;
            use Carrier\\Menu\\Module;
            use Carrier\\Session\\Session;
            use Carrier\\Terminal\\KeyCode;
            use Carrier\\Terminal\\Terminal;

            #[Door('{$key}', title: '{$class}')]
            final class {$class} extends Module
            {
                public function handle(Session \$session, Terminal \$terminal): void
                {
                    \$terminal->cls()->writeln('|14{$class}|07 — press Q to quit.');

                    while (true) {
                        \$key = \$terminal->readKey();

                        if (\$key === null || \$key->isChar('Q') || \$key->is(KeyCode::Escape)) {
                            return;
                        }

                        \$terminal->text((string) \$key);
                    }
                }
            }

            PHP, 'It shows up in door menus automatically.');
    }

    private function create(string $path, string $contents, string $hint): ExitCode
    {
        $full = root_path($path);

        if (is_file($full)) {
            $this->error("{$path} already exists.");

            return ExitCode::ERROR;
        }

        is_dir(dirname($full)) || mkdir(dirname($full), 0o775, true);
        file_put_contents($full, $contents);
        $this->success("Created {$path}");
        $this->writeln($hint);

        return ExitCode::SUCCESS;
    }

    private function className(string $name): string
    {
        return str_replace(' ', '', ucwords(str_replace(['-', '_'], ' ', $name)));
    }
}
