<?php

declare(strict_types=1);

namespace Carrier\Console\Commands;

use Carrier\Acs\Acs;
use Carrier\Menu\Action;
use Carrier\Menu\MenuRegistry;
use Tempest\Console\ConsoleCommand;
use Tempest\Console\ExitCode;
use Tempest\Console\HasConsole;

final class MenuCommand
{
    use HasConsole;

    public function __construct(
        private readonly MenuRegistry $menus,
        private readonly Acs $acs,
    ) {
    }

    #[ConsoleCommand(
        'menu:list',
        description: 'List menus and options, and check ACS strings and targets',
    )]
    public function list(): ExitCode
    {
        $problems = [];

        foreach ($this->menus->all() as $name => $menu) {
            $this->writeln();
            $this->writeln(sprintf('<strong>%s</strong>  %s%s%s', $name, $menu->title, $menu->acs ? "  acs={$menu->acs}" : '', $menu->art ? "  art={$menu->art}" : ''));

            foreach ([...$menu->onEnter, ...($menu->forward ? [Action::goto($menu->forward)] : [])] as $step) {
                $this->writeln(sprintf('  %-6s %-28s %s', '(enter)', '', $this->describe($step)));
            }

            foreach ($menu->options as $option) {
                $this->writeln(sprintf('  %-6s %-28s %-32s %s', $option->key, $option->label, $option->action ? $this->describe($option->action) : 'NO ACTION', (string) $option->acs));

                if ($option->acs !== null && ($error = $this->acs->validate($option->acs)) !== null) {
                    $problems[] = "{$name}/{$option->key}: {$error}";
                }

                if ($option->action?->type === Action::GOTO && ! $this->menus->has((string) $option->action->target)) {
                    $problems[] = "{$name}/{$option->key}: menu '{$option->action->target}' is not defined";
                }

                if ($option->action?->type === Action::MODULE && ! class_exists((string) $option->action->target)) {
                    $problems[] = "{$name}/{$option->key}: module {$option->action->target} does not exist";
                }
            }

            if ($menu->listDoors) {
                $this->writeln('  1..    (doors)');
            }
        }

        foreach ($problems as $problem) {
            $this->error($problem);
        }

        return $problems === [] ? ExitCode::SUCCESS : ExitCode::ERROR;
    }

    private function describe(Action $action): string
    {
        return match ($action->type) {
            Action::MODULE => 'module ' . substr(strrchr('\\' . $action->target, '\\') ?: '', 1),
            Action::CALL => 'closure',
            default => trim($action->type . ' ' . (is_string($action->target) ? $action->target : '')),
        };
    }
}
