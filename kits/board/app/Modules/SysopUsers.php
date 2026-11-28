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

/** Sysop user editor: level, flags, groups, lock, password reset, delete. */
final class SysopUsers extends Module
{
    protected string $activity = 'Sysop: user editor';

    public function handle(Session $session, Terminal $terminal): void
    {
        $selected = 0;

        while (true) {
            $users = User::select()->orderBy('id')->all();
            $this->header($terminal, $session, 'User editor');
            $terminal->writeln('|08    #  Handle              Lvl  Flags      Groups              Locked  Last on');
            $rows = array_map(static fn (User $u) => sprintf(
                ' |08%4d  |11%s |15%3d  |07%s |03%s %s  |08%s',
                $u->key(),
                Fmt::cell($u->handle, 19),
                $u->securityLevel,
                Fmt::cell($u->flags ?: '-', 10),
                Fmt::cell(implode(',', $u->groups ?? []), 19),
                $u->setting('locked', false) ? '|12yes   ' : '|08no    ',
                Fmt::ago($u->lastLoginAt),
            ), $users);

            $picked = (new Picker($terminal, $rows, 5, $terminal->info->rows - 6, selected: $selected))->run();

            if (! is_int($picked)) {
                return;
            }

            $selected = $picked;
            $this->edit($session, $terminal, $users[$picked]);
        }
    }

    private function edit(Session $session, Terminal $terminal, User $user): void
    {
        while (true) {
            $this->header($terminal, $session, 'Editing ' . $user->handle);
            $fields = [
                'L' => ['Security level', (string) $user->securityLevel . ' (' . $session->config->level($user->securityLevel)->name . ')'],
                'F' => ['Flags', $user->flags ?: '-'],
                'G' => ['Groups', implode(', ', $user->groups ?? [])],
                'K' => ['Locked', $user->setting('locked', false) ? 'yes' : 'no'],
                'P' => ['Reset password', ''],
                'D' => ['Delete user', ''],
            ];

            foreach ($fields as $key => [$label, $value]) {
                $terminal->writeln(sprintf('  |08[|15%s|08] |03%s |15%s', $key, Fmt::cell($label, 16), PipeCodes::escape($value)));
            }

            $terminal->write("\r\n|08[|15Q|08]uit » ");
            $choice = $terminal->hotkey('LFGKPDQ', escapable: true);
            $terminal->writeln();

            switch ($choice) {
                case 'L':
                    $level = $terminal->ask('|03Level (0-255) |08» |15', 3, default: (string) $user->securityLevel, allow: '0-9');
                    $user->securityLevel = max(0, min(255, (int) $level));
                    break;
                case 'F':
                    $user->flags = strtoupper(preg_replace('/[^A-Za-z]/', '', (string) $terminal->ask('|03Flags (letters A-Z) |08» |15', 26, default: $user->flags)) ?? '');
                    break;
                case 'G':
                    $groups = (string) $terminal->ask('|03Groups (comma separated) |08» |15', 120, default: implode(',', $user->groups ?? []));
                    $user->groups = array_values(array_filter(array_map(static fn ($g) => strtolower(trim($g)), explode(',', $groups))));
                    break;
                case 'K':
                    $user->putSetting('locked', ! $user->setting('locked', false));

                    if ($user->setting('locked') && ($online = $session->nodes->findUser($user->key())) !== null && $online !== $session) {
                        $online->disconnect('Account locked by the sysop');
                    }
                    break;
                case 'P':
                    $password = bin2hex(random_bytes(4));
                    $user->setPassword($password);
                    $terminal->writeln("\r\n|07New password: |15{$password}|07  (tell the user to change it)")->pause();
                    break;
                case 'D':
                    if ($user->key() !== $session->user()->key() && $terminal->confirm('|12Delete ' . PipeCodes::escape($user->handle) . '?', false)) {
                        $session->nodes->findUser($user->key())?->disconnect('Account deleted');
                        $user->delete();

                        return;
                    }
                    break;
                default:
                    return;
            }

            $user->save();
        }
    }
}
