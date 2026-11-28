<?php

declare(strict_types=1);

namespace App\Modules;

use App\Config\BoardConfig;
use App\Models\Mail;
use Carrier\Auth\User;
use Carrier\Menu\Module;
use Carrier\Menu\Next;
use Carrier\Session\Session;
use Carrier\Terminal\PipeCodes;
use Carrier\Terminal\Terminal;
use DateTimeImmutable;

/**
 * New user application. The first account created becomes the sysop.
 */
final class Apply extends Module
{
    protected string $activity = 'Applying for an account';

    public function __construct(private readonly BoardConfig $board)
    {
    }

    public function handle(Session $session, Terminal $terminal): ?Next
    {
        if (! $this->board->newUsers) {
            $terminal->writeln("\r\n|14This board is closed to new users right now.|07")->pause();

            return Next::menu($session->config->startMenu);
        }

        if ($this->art($session, 'newuser') === null) {
            $this->header($terminal, $session, 'New user application');
            $terminal->writeln('|07Pick a handle — the name everyone here will know you by.');
            $terminal->writeln('|08Letters, digits, space, dot, dash and underscore. 2 to 24 characters. Esc cancels.|07');
        }

        $handle = $this->askHandle($terminal);

        if ($handle === null) {
            return Next::menu($session->config->startMenu);
        }

        $password = $this->askPassword($terminal);
        $answers = [];

        foreach ($this->board->newUserQuestions as $field) {
            $answers[$field] = match ($field) {
                'real_name' => trim((string) $terminal->ask("\r\n|03Real name |08(optional) » |15", 48)),
                'location' => trim((string) $terminal->ask("\r\n|03Location |08(city, country) » |15", 48)),
                'email' => trim((string) $terminal->ask("\r\n|03E-mail |08(optional, only the sysop sees it) » |15", 96)),
                default => null,
            };
        }

        $terminal->writeln("\r\n");
        $terminal->writeln('|08' . str_repeat("\u{2500}", 40));
        $terminal->writeln('|07Handle    |15' . PipeCodes::escape($handle));

        foreach ($answers as $field => $value) {
            $terminal->writeln('|07' . str_pad(ucwords(str_replace('_', ' ', $field)), 10) . '|15' . PipeCodes::escape((string) $value));
        }

        $terminal->writeln('|07Terminal  |15' . PipeCodes::escape($terminal->info->describe()));
        $terminal->writeln('|08' . str_repeat("\u{2500}", 40));

        if (! $terminal->confirm("\r\n|07Create this account?", true)) {
            return Next::menu($session->config->startMenu);
        }

        $config = $session->config;
        $first = User::count()->execute() === 0;
        $user = User::register(
            $handle,
            $password,
            $first ? $config->sysopLevel : $config->newUserLevel,
            $first ? ['users', 'sysops'] : ['users'],
            realName: ($answers['real_name'] ?? '') ?: null,
            location: ($answers['location'] ?? '') ?: null,
            email: ($answers['email'] ?? '') ?: null,
        );

        $sysop = User::select()->where('securityLevel >= ? AND id != ?', $config->sysopLevel, $user->key())->orderBy('id')->first();

        Mail::create(
            fromUserId: $sysop?->key(),
            fromName: $sysop?->handle ?? $config->sysop,
            toUserId: $user->key(),
            subject: 'Welcome to ' . $config->name,
            createdAt: new DateTimeImmutable(),
            body: "Hi {$user->handle},\n\nWelcome aboard! A few pointers:\n\n"
                . "- Read the bulletins (B) for house rules.\n"
                . "- Say hello in the message areas (M) and leave a oneliner (O).\n"
                . "- Door games are under D, and the teleconference is under C.\n"
                . "- Change your theme, menu style and baud emulation under S.\n\n"
                . "See you around,\n" . ($sysop?->handle ?? $config->sysop),
        );

        $terminal->writeln("\r\n|10Account created.|07" . ($first ? ' |14You are the first user, so you are the sysop.|07' : ''));
        \Amp\delay(0.8);

        return Login::complete($session, $user);
    }

    private function askHandle(Terminal $terminal): ?string
    {
        while (true) {
            $handle = $terminal->ask("\r\n|03Handle |08» |15", 24, escapable: true);

            if ($handle === null) {
                return null;
            }

            $handle = trim(preg_replace('/\s+/', ' ', $handle) ?? '');
            $reserved = array_map(strtolower(...), $this->board->reservedHandles);

            $problem = match (true) {
                $handle === '' => 'A handle is required.',
                ! preg_match($this->board->handlePattern, $handle) => 'That handle has characters we do not allow.',
                in_array(strtolower($handle), $reserved, true) => 'That handle is reserved.',
                User::findByHandle($handle) !== null => 'Someone already uses that handle.',
                default => null,
            };

            if ($problem === null) {
                return $handle;
            }

            $terminal->writeln("\r\n|12{$problem}|07");
        }
    }

    private function askPassword(Terminal $terminal): string
    {
        $minimum = $this->board->minPasswordLength;

        while (true) {
            $password = $terminal->password("\r\n|03Password |08({$minimum}+ characters) » |15");
            $confirm = $terminal->password("\r\n|03Again |08» |15");

            if (mb_strlen($password) < $minimum) {
                $terminal->writeln("\r\n|12At least {$minimum} characters, please.|07");
            } elseif ($password !== $confirm) {
                $terminal->writeln("\r\n|12Those don't match.|07");
            } else {
                return $password;
            }
        }
    }
}
