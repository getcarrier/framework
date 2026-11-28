<?php

declare(strict_types=1);

namespace App\Modules;

use App\Support\Activity;
use App\Support\ChatRoom;
use Carrier\Menu\Module;
use Carrier\Session\NodeMessage;
use Carrier\Session\Session;
use Carrier\Terminal\Ansi;
use Carrier\Terminal\PipeCodes;
use Carrier\Terminal\Terminal;

/**
 * Multi-node chat. Split screen: a scrolling region for the conversation, an input line
 * at the bottom. Lines from other nodes are printed into the region from their fibers while
 * this caller types, using save/restore cursor so the input line is not disturbed.
 */
final class Teleconference extends Module
{
    protected string $activity = 'In the teleconference';

    public function __construct(private readonly ChatRoom $room)
    {
    }

    public function handle(Session $session, Terminal $terminal): void
    {
        if (! $terminal->info->ansi) {
            $terminal->writeln("\r\n|12The teleconference needs an ANSI terminal.|07")->pause();

            return;
        }

        $rows = $terminal->info->rows;
        $bottom = $rows - 2;
        $deliver = static function (string $line) use ($terminal, $bottom): void {
            $typing = $terminal->attr->copy();
            $terminal->raw(Ansi::SAVE . Ansi::goto(1, $bottom) . "\r\n");
            $terminal->write($line . '|07');
            [$terminal->attr->fg, $terminal->attr->bg] = [$typing->fg, $typing->bg];
            $terminal->raw(Ansi::RESTORE . $typing->sgr($terminal->colors()));
        };

        $this->layout($terminal, $bottom);

        foreach ($this->room->history() as $line) {
            $terminal->raw(Ansi::goto(1, $bottom) . "\r\n")->write($line . '|07');
        }

        $this->room->join($session, $deliver);
        Activity::mark($session, 'C');
        $session->available = false;

        try {
            while (true) {
                $terminal->gotoXY(1, $rows)->clearEol()->write('|11' . PipeCodes::escape($session->handle()) . '|08> |15');
                $line = trim((string) $terminal->readLine(max: max(10, min(200, $terminal->info->cols - mb_strlen($session->handle()) - 4))));

                if ($line === '') {
                    continue;
                }

                if ($line[0] !== '/' || str_starts_with($line, '/me ')) {
                    $this->room->say($session, $line);
                    continue;
                }

                [$command, $rest] = array_pad(explode(' ', $line, 2), 2, '');

                match (strtolower($command)) {
                    '/q', '/quit', '/exit' => throw new LeaveChat(),
                    '/w', '/who' => $deliver('|08*** |07Here: |11' . implode('|07, |11', array_map(static fn (Session $s) => PipeCodes::escape($s->handle()) . "|08({$s->node})", $this->room->members()))),
                    '/msg', '/page' => $this->page($session, $rest, $deliver),
                    '/clear' => $this->layout($terminal, $bottom),
                    default => $deliver('|08*** |07Commands: |15/who /me <action> /msg <node> <text> /clear /quit'),
                };
            }
        } catch (LeaveChat) {
            // normal exit
        } finally {
            $this->room->leave($session);
            $session->available = true;
            $terminal->raw(Ansi::resetScrollRegion())->reset();
        }
    }

    private function layout(Terminal $terminal, int $bottom): void
    {
        $width = min(80, $terminal->info->cols);
        $terminal->cls();
        $terminal->writeln('|00|23 Teleconference ' . str_repeat(' ', max(0, $width - 42)) . '/who /me /msg /quit |07|16');
        $terminal->raw(Ansi::scrollRegion(2, $bottom));
        $terminal->gotoXY(1, $bottom + 1)->write('|08' . str_repeat("\u{2500}", $width) . '|07');
    }

    private function page(Session $session, string $rest, \Closure $deliver): void
    {
        [$node, $text] = array_pad(explode(' ', $rest, 2), 2, '');

        if (! ctype_digit($node) || trim($text) === '') {
            $deliver('|08*** |07Usage: /msg <node> <text>');

            return;
        }

        $sent = $session->nodes->send((int) $node, new NodeMessage(trim($text), $session->handle(), $session->node, NodeMessage::PAGE));
        $deliver($sent ? "|08*** |07Message sent to node {$node}." : "|08*** |12Nobody is on node {$node}.");
    }
}

final class LeaveChat extends \RuntimeException
{
}
