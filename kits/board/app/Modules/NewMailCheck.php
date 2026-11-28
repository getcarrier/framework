<?php

declare(strict_types=1);

namespace App\Modules;

use App\Models\Mail as Letter;
use Carrier\Menu\Module;
use Carrier\Menu\ModuleRunner;
use Carrier\Session\Session;
use Carrier\Terminal\Terminal;

/** Logon step: "You have 2 new letters. Read them now?" */
final class NewMailCheck extends Module
{
    public function handle(Session $session, Terminal $terminal, ModuleRunner $modules): void
    {
        $unread = Letter::unreadFor($session->user()->key());

        if ($unread === 0) {
            return;
        }

        $terminal->cls()->writeln("\r\n|14  \u{2709}  You have |15{$unread}|14 new letter" . ($unread === 1 ? '' : 's') . '.|07');

        if ($terminal->confirm("\r\n|07  Read " . ($unread === 1 ? 'it' : 'them') . ' now?', true)) {
            $modules->run(Mail::class, $session, ['unreadOnly' => true]);
        }
    }
}
