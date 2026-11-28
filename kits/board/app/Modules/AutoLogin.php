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
 * Skip the login screen when the transport already identified the caller:
 * SSH verified the password itself; RLogin passes handle and password along.
 */
final class AutoLogin extends Module
{
    public function __construct(private readonly Authenticator $auth)
    {
    }

    public function handle(Session $session, Terminal $terminal): ?Next
    {
        $credentials = $session->connection->credentials();

        if ($credentials === null || $session->isLoggedIn() || isset($session->data['auto_login_tried'])) {
            return null;
        }

        $session->data['auto_login_tried'] = true;

        $user = match (true) {
            $credentials->verified => User::findByHandle($credentials->username),
            $credentials->password !== null => $this->auth->attempt($credentials->username, $credentials->password, $session->connection->remoteAddress()),
            default => null,
        };

        if ($user === null) {
            return null;
        }

        $terminal->writeln("\r\n|07Welcome back, |15" . \Carrier\Terminal\PipeCodes::escape($user->handle) . '|07. Logged in by ' . strtoupper($session->connection->protocol()) . '.');

        return Login::complete($session, $user);
    }
}
