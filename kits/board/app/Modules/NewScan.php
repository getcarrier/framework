<?php

declare(strict_types=1);

namespace App\Modules;

use App\Models\MessagePointer;
use Carrier\Menu\Module;
use Carrier\Menu\ModuleRunner;
use Carrier\Session\Session;
use Carrier\Terminal\PipeCodes;
use Carrier\Terminal\Terminal;

/** Walk every area with unread messages. */
final class NewScan extends Module
{
    protected string $activity = 'Scanning for new messages';

    public function handle(Session $session, Terminal $terminal, ModuleRunner $modules, bool $quiet = false): void
    {
        $userId = $session->user()->key();
        $found = 0;

        if (! $quiet) {
            $terminal->cls()->writeln("\r\n|11  Scanning message areas...|07\r\n");
        }

        foreach (AreaSelect::readable($session) as $area) {
            $new = $area->unreadFor($userId);

            if ($new === 0) {
                continue;
            }

            $found++;
            $terminal->write(sprintf('  |14%3d|07 new in |15%s|07. ', $new, PipeCodes::escape($area->name)));
            $answer = $terminal->hotkey("YNQ\r");
            $terminal->writeln();

            if ($answer === 'Q') {
                return;
            }

            if ($answer === 'N') {
                if ($terminal->confirm('    |08Mark them read?', false)) {
                    MessagePointer::mark($userId, $area->key(), $area->newestId());
                }

                continue;
            }

            $modules->run(MessageReader::class, $session, ['areaId' => $area->key(), 'newOnly' => true]);
            $terminal->cls()->writeln();
        }

        if ($found === 0 && ! $quiet) {
            $terminal->writeln('|07  Nothing new. You are all caught up.');
            $terminal->pause();
        }
    }
}
