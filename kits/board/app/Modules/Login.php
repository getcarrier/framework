<?php

declare(strict_types=1);

namespace App\Modules;

use Carrier\Auth\User;
use Carrier\Auth\Authenticator;
use Carrier\Menu\Module;
use Carrier\Menu\Next;
use Carrier\Session\Session;
use Carrier\Terminal\Terminal;

/**
 * Handle + password. With login art containing %ET1 (handle) and %ET2 (password) the fields
 * are drawn where the artist put them; otherwise plain prompts are used.
 */
final class Login extends Module
{
    protected string $activity = 'Logging in';

    public function __construct(private readonly Authenticator $auth)
    {
    }

    public function handle(Session $session, Terminal $terminal): ?Next
    {
        $address = $session->connection->remoteAddress();

        for ($attempt = 1; $attempt <= 3; $attempt++) {
            if ($this->auth->isThrottled($address)) {
                $terminal->writeln("\r\n|12Too many failed logins. |07Try again in a few minutes.");

                return Next::logoff();
            }

            $screen = $this->art($session, 'login');
            $handleView = $screen?->view('ET1');
            $passwordView = $screen?->view('ET2');

            if ($handleView !== null && $passwordView !== null) {
                $terminal->gotoXY($handleView->col, $handleView->row);
                $handle = (string) $terminal->readLine(max: 24, field: $handleView->width, fieldColor: $handleView->color(true));
                $terminal->gotoXY($passwordView->col, $passwordView->row);
                $password = (string) $terminal->readLine(max: 64, mask: $terminal->passwordChar, field: $passwordView->width, fieldColor: $passwordView->color(true));
                $terminal->gotoXY(1, max($passwordView->row + 2, $screen->height() + 1));
            } else {
                if ($screen === null) {
                    $terminal->writeln();
                }

                $handle = trim((string) $terminal->ask("\r\n|03Handle |08» |15", 24, escapable: true));

                if ($handle === '') {
                    return null;
                }

                $password = $terminal->password("\r\n|03Password |08» |15");
                $terminal->writeln();
            }

            $handle = trim($handle);

            if ($handle === '') {
                return null;
            }

            if (strtolower($handle) === 'new') {
                return Next::menu('apply');
            }

            $user = $this->auth->attempt($handle, $password, $address);

            if ($user !== null) {
                return self::complete($session, $user);
            }

            $terminal->writeln("\r\n|12Unknown handle or wrong password.|07 " . (3 - $attempt > 0 ? '|08(' . (3 - $attempt) . ' tries left)|07' : ''));
            \Amp\delay(1.0);
        }

        $terminal->writeln("\r\n|12Three strikes.|07 Hanging up.");

        return Next::logoff();
    }

    /** Shared by Login, Apply and AutoLogin: handle a duplicate login, then log in. */
    public static function complete(Session $session, User $user): ?Next
    {
        $terminal = $session->terminal;
        $other = $session->nodes->findUser($user->key());

        if ($other !== null && $other !== $session) {
            $terminal->writeln("\r\n|14You are already online on node {$other->node}.");

            if (! $terminal->confirm('|07Disconnect that call and continue here?', true)) {
                return Next::logoff();
            }

            $other->terminal->writeln("\r\n\r\n|12You logged in on another node. Goodbye!|07");
            $other->disconnect('Logged in elsewhere');
        }

        if ($user->setting('locked', false)) {
            $terminal->writeln("\r\n|12This account is locked.|07 Leave a note for the sysop under handle 'new'.");

            return Next::logoff();
        }

        $session->login($user);

        return Next::reset('logon');
    }
}
