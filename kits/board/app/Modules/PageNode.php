<?php

declare(strict_types=1);

namespace App\Modules;

use Carrier\Menu\Module;
use Carrier\Menu\ModuleRunner;
use Carrier\Session\NodeMessage;
use Carrier\Session\Session;
use Carrier\Terminal\PipeCodes;
use Carrier\Terminal\Terminal;

/** Send a one-off message to another node. */
final class PageNode extends Module
{
    protected string $activity = 'Paging another node';

    public function handle(Session $session, Terminal $terminal, ModuleRunner $modules, bool $sysop = false): void
    {
        $others = array_values(array_filter($session->nodes->online(), static fn (Session $s) => $s !== $session && (! $sysop || $s->isSysop())));

        if ($sysop && $others === []) {
            $terminal->writeln("\r\n|14The sysop isn't around right now.|07");

            if ($terminal->confirm('|07Leave a note instead?', true)) {
                $modules->run(Feedback::class, $session);
            }

            return;
        }

        if ($others === []) {
            $terminal->writeln("\r\n|07Nobody else is online right now.")->pause();

            return;
        }

        $terminal->writeln("\r\n");

        foreach ($others as $other) {
            $terminal->writeln(sprintf('  |15%2d |11%s |08%s', $other->node, PipeCodes::escape($other->handle()), PipeCodes::escape($other->activity)));
        }

        $target = $sysop && count($others) === 1 ? $others[0]->node : (int) $terminal->ask("\r\n|03Node |08» |15", 3, allow: '0-9');
        $text = trim((string) $terminal->ask("\r\n|03Message |08» |15", 200, escapable: true));
        $terminal->writeln();

        if ($text === '') {
            return;
        }

        $sent = $session->nodes->send($target, new NodeMessage($text, $session->handle(), $session->node, NodeMessage::PAGE));
        $terminal->writeln($sent ? '|10Sent.|07' : '|12Nobody is on that node.|07');
        \Amp\delay(0.6);
    }
}
