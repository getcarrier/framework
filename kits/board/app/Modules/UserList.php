<?php

declare(strict_types=1);

namespace App\Modules;

use Carrier\Auth\User;
use App\Support\Fmt;
use Carrier\Menu\Module;
use Carrier\Session\Session;
use Carrier\Terminal\PipeCodes;
use Carrier\Terminal\Terminal;
use Carrier\Terminal\Widgets\Picker;

final class UserList extends Module
{
    protected string $activity = 'Browsing the user list';

    public function handle(Session $session, Terminal $terminal): void
    {
        $users = User::select()->orderByRaw('lower(handle)')->all();

        while (true) {
            $this->header($terminal, $session, 'Users (' . count($users) . ')', 'userlist');
            $terminal->writeln('|08  Handle              Level        Location              Calls  Last on');
            $rows = array_map(static fn (User $u) => sprintf(
                '  |11%s |07%s |03%s |15%5d  |08%s',
                Fmt::cell($u->handle, 19),
                Fmt::cell($session->config->level($u->securityLevel)->name, 12),
                Fmt::cell($u->location, 21),
                $u->calls,
                Fmt::ago($u->lastLoginAt),
            ), $users);

            $picked = (new Picker($terminal, $rows, 5, $terminal->info->rows - 6))->run();

            if (! is_int($picked)) {
                return;
            }

            $this->profile($session, $terminal, $users[$picked]);
        }
    }

    private function profile(Session $session, Terminal $terminal, User $user): void
    {
        $this->header($terminal, $session, 'Profile: ' . $user->handle);
        $online = $session->nodes->findUser($user->key());
        $rows = [
            'Handle' => $user->handle,
            'Location' => $user->location ?: '—',
            'Level' => $session->config->level($user->securityLevel)->name,
            'Member since' => $user->createdAt?->format('Y-m-d') ?? '?',
            'Last on' => Fmt::ago($user->lastLoginAt),
            'Calls' => (string) $user->calls,
            'Posts' => (string) $user->posts,
            'Status' => $online ? "Online on node {$online->node}: {$online->activity}" : 'Offline',
        ];

        foreach ($rows as $label => $value) {
            $terminal->writeln(sprintf('  |03%s |15%s', Fmt::cell($label, 14), PipeCodes::escape((string) $value)));
        }

        $terminal->writeln()->pause();
    }
}
