<?php

declare(strict_types=1);

namespace App\Support;

use Carrier\Session\Session;
use Carrier\Terminal\PipeCodes;
use Tempest\Container\Singleton;

/**
 * The multi-node teleconference. Members register a callback that prints a line on their
 * screen; every session lives in this process, so delivery is a function call.
 */
#[Singleton]
final class ChatRoom
{
    /** @var array<int, array{session: Session, deliver: \Closure(string): void}> */
    private array $members = [];

    /** @var list<string> */
    private array $history = [];

    /** @param \Closure(string): void $deliver receives a pipe-coded line */
    public function join(Session $session, \Closure $deliver): void
    {
        $this->members[$session->node] = ['session' => $session, 'deliver' => $deliver];
        $this->system('|10' . PipeCodes::escape($session->handle()) . ' |02joined the teleconference.');
    }

    public function leave(Session $session): void
    {
        if (isset($this->members[$session->node])) {
            unset($this->members[$session->node]);
            $this->system('|12' . PipeCodes::escape($session->handle()) . ' |04left the teleconference.');
        }
    }

    public function say(Session $session, string $text): void
    {
        $handle = PipeCodes::escape($session->handle());
        $text = PipeCodes::escape($text);

        $line = str_starts_with($text, '/me ')
            ? '|13* ' . $handle . ' ' . substr($text, 4)
            : '|08' . date('H:i') . ' |11' . $handle . '|08>|07 ' . $text;

        $this->broadcast($line);
    }

    public function system(string $line): void
    {
        $this->broadcast('|08' . date('H:i') . ' |08*** ' . $line);
    }

    /** @return list<Session> */
    public function members(): array
    {
        return array_values(array_map(static fn (array $m) => $m['session'], $this->members));
    }

    /** @return list<string> */
    public function history(int $lines = 15): array
    {
        return array_slice($this->history, -$lines);
    }

    private function broadcast(string $line): void
    {
        $this->history[] = $line;
        $this->history = array_slice($this->history, -100);

        foreach ($this->members as $node => $member) {
            try {
                ($member['deliver'])($line);
            } catch (\Throwable) {
                unset($this->members[$node]);
            }
        }
    }
}
