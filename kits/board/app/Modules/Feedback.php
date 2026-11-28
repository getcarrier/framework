<?php

declare(strict_types=1);

namespace App\Modules;

use Carrier\Auth\User;
use Carrier\Menu\Module;
use Carrier\Session\Session;
use Carrier\Terminal\Terminal;

/** Leave a private note for the sysop. */
final class Feedback extends Module
{
    protected string $activity = 'Writing to the sysop';

    public function handle(Session $session, Terminal $terminal): void
    {
        $sysop = User::select()->where('securityLevel >= ?', $session->config->sysopLevel)->orderBy('id')->first();

        if ($sysop === null) {
            $terminal->writeln("\r\n|12There is no sysop account yet.|07")->pause();

            return;
        }

        Mail::write($session, $sysop->handle);
    }
}
