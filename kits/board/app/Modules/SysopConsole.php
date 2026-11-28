<?php

declare(strict_types=1);

namespace App\Modules;

use App\Models\Conference;
use App\Models\MessageArea;
use Carrier\Acs\Acs;
use Carrier\Menu\Module;
use Carrier\Session\NodeMessage;
use Carrier\Session\Session;
use Carrier\Terminal\PipeCodes;
use Carrier\Terminal\Terminal;
use Carrier\Terminal\Widgets\Pager;

/** Smaller sysop tools: broadcast, kick, system log, new message areas. */
final class SysopConsole extends Module
{
    protected string $activity = 'Sysop console';

    public function __construct(private readonly Acs $acs)
    {
    }

    public function handle(Session $session, Terminal $terminal, string $tool = 'broadcast'): void
    {
        match ($tool) {
            'broadcast' => $this->broadcast($session, $terminal),
            'kick' => $this->kick($session, $terminal),
            'log' => $this->log($session, $terminal),
            'area' => $this->area($session, $terminal),
            default => null,
        };
    }

    private function broadcast(Session $session, Terminal $terminal): void
    {
        $text = trim((string) $terminal->ask("\r\n|03Broadcast to every node |08» |15", 200, escapable: true));

        if ($text !== '') {
            $count = $session->nodes->broadcast(new NodeMessage($text, $session->handle(), $session->node, NodeMessage::BROADCAST), $session);
            $terminal->writeln("\r\n|10Sent to {$count} node(s).|07");
            \Amp\delay(0.7);
        }
    }

    private function kick(Session $session, Terminal $terminal): void
    {
        $terminal->writeln();

        foreach ($session->nodes->sessions() as $node => $other) {
            $terminal->writeln(sprintf('  |15%2d |11%s |08%s %s', $node, PipeCodes::escape($other->handle()), PipeCodes::escape($other->activity), $other->connection->remoteAddress()));
        }

        $node = (int) $terminal->ask("\r\n|03Kick node |08» |15", 3, allow: '0-9');
        $target = $session->nodes->node($node);

        if ($target === null || $target === $session) {
            return;
        }

        $reason = trim((string) $terminal->ask("\r\n|03Reason |08» |15", 60)) ?: 'Disconnected by the sysop';
        $target->terminal->writeln("\r\n\r\n|12*** " . PipeCodes::escape($reason) . ' ***|07');
        $target->disconnect($reason);
        $terminal->writeln("\r\n|10Node {$node} disconnected.|07");
        \Amp\delay(0.7);
    }

    private function log(Session $session, Terminal $terminal): void
    {
        $file = $session->config->storage('logs/carrier.log');
        $lines = is_file($file) ? array_slice(file($file, FILE_IGNORE_NEW_LINES) ?: [], -200) : [];
        $terminal->cls()->writeln('|00|23 System log (last 200 lines) |07|16');
        Pager::show($terminal, array_map(static fn (string $l) => '|07' . PipeCodes::escape(mb_strimwidth($l, 0, 79)), $lines), 1);
    }

    private function area(Session $session, Terminal $terminal): void
    {
        $terminal->cls()->writeln('|00|23 New message area |07|16')->writeln();

        foreach (Conference::select()->orderBy('sort')->all() as $conference) {
            $terminal->writeln(sprintf('  |15%s |07%s', str_pad($conference->key, 12), PipeCodes::escape($conference->name)));
        }

        $conferenceKey = strtolower(trim((string) $terminal->ask("\r\n|03Conference key (new or existing) |08» |15", 24, allow: 'a-zA-Z0-9_-', escapable: true)));

        if ($conferenceKey === '') {
            return;
        }

        $conference = Conference::select()->where('key = ?', $conferenceKey)->first()
            ?? Conference::create(key: $conferenceKey, name: trim((string) $terminal->ask("\r\n|03Conference name |08» |15", 48)) ?: ucfirst($conferenceKey), sort: 99);

        $key = strtolower(trim((string) $terminal->ask("\r\n|03Area key |08» |15", 24, allow: 'a-zA-Z0-9_-')));
        $name = trim((string) $terminal->ask("\r\n|03Area name |08» |15", 48));
        $description = trim((string) $terminal->ask("\r\n|03Description |08» |15", 120));
        $write = trim((string) $terminal->ask("\r\n|03Who may post? |08(ACS, e.g. SL20) » |15", 60, default: 'SL20'));

        if ($key === '' || $name === '' || MessageArea::count()->where('key = ?', $key)->execute() > 0) {
            $terminal->writeln("\r\n|12Key missing or taken.|07")->pause();

            return;
        }

        if (($error = $this->acs->validate($write)) !== null) {
            $terminal->writeln("\r\n|12" . PipeCodes::escape($error) . '|07')->pause();

            return;
        }

        MessageArea::create(
            conferenceId: (int) $conference->id->value,
            key: $key,
            name: $name,
            description: $description,
            acsWrite: $write,
            sort: 99,
        );
        $terminal->writeln("\r\n|10Area created.|07");
        \Amp\delay(0.7);
    }
}
