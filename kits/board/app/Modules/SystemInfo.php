<?php

declare(strict_types=1);

namespace App\Modules;

use App\Models\Caller;
use App\Models\DoorScore;
use App\Models\Message;
use App\Models\Oneliner;
use Carrier\Auth\User;
use App\Support\Fmt;
use Carrier\Art\Mci;
use Carrier\Carrier;
use Carrier\Menu\Module;
use Carrier\Session\Session;
use Carrier\Terminal\PipeCodes;
use Carrier\Terminal\Terminal;
use Tempest\Database\Direction;

final class SystemInfo extends Module
{
    protected string $activity = 'Reading system stats';

    public function handle(Session $session, Terminal $terminal): void
    {
        $this->header($terminal, $session, 'System information', 'sysinfo');
        $user = $session->user();

        $left = [
            'Board' => $session->config->name,
            'Sysop' => $session->config->sysop,
            'Location' => $session->config->location,
            'Software' => 'Carrier ' . Carrier::VERSION . ' / PHP ' . PHP_VERSION,
            'Uptime' => Mci::duration($session->nodes->uptime()),
            'Nodes' => count($session->nodes->sessions()) . ' busy of ' . $session->nodes->maxNodes(),
            'Users' => (string) User::count()->execute(),
            'Calls' => (string) Caller::count()->execute(),
            'Messages' => (string) Message::count()->execute(),
            'Oneliners' => (string) Oneliner::count()->execute(),
        ];

        $right = [
            'You' => $user->handle,
            'Level' => $session->level()->name . " ({$user->securityLevel})",
            'Calls' => (string) $user->calls,
            'Posts' => (string) $user->posts,
            'Time left' => ($session->minutesLeft() ?? '∞') . ' min today',
            'Terminal' => $terminal->info->describe(),
            'Via' => strtoupper($session->connection->protocol()) . ($session->connection->isSecure() ? ' (encrypted)' : ''),
            'Baud' => $terminal->baud > 0 ? $terminal->baud . ' bps (emulated)' : 'unthrottled',
        ];

        $leftRows = array_map(null, array_keys($left), array_values($left));
        $rightRows = array_map(null, array_keys($right), array_values($right));

        for ($i = 0; $i < max(count($leftRows), count($rightRows)); $i++) {
            [$lk, $lv] = $leftRows[$i] ?? ['', ''];
            [$rk, $rv] = $rightRows[$i] ?? ['', ''];
            $terminal->writeln(sprintf('  |03%s|15%s  |03%s|15%s', Fmt::cell($lk, 11), Fmt::cell($lv, 27), Fmt::cell($rk, 10), Fmt::cell($rv, 27)));
        }

        $terminal->writeln()->writeln('  |14Top callers                       |14Door legends');
        $callers = User::select()->orderBy('calls', Direction::DESC)->limit(5)->all();
        $scores = DoorScore::select()->orderBy('score', Direction::DESC)->limit(5)->all();

        for ($i = 0; $i < 5; $i++) {
            $c = $callers[$i] ?? null;
            $s = $scores[$i] ?? null;
            $terminal->writeln(sprintf(
                '  |07%s |08%s  |07%s |08%s',
                Fmt::cell($c?->handle ?? '', 18),
                Fmt::cell($c ? $c->calls . ' calls' : '', 14),
                Fmt::cell($s?->handle ?? '', 16),
                $s ? PipeCodes::escape("{$s->score} in {$s->door}") : '',
            ));
        }

        $terminal->writeln()->pause();
    }
}
