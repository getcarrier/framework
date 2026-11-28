<?php

declare(strict_types=1);

namespace App\Modules;

use App\Config\BoardConfig;
use App\Models\Oneliner;
use App\Support\Activity;
use App\Support\Fmt;
use Carrier\Menu\Module;
use Carrier\Session\Session;
use Carrier\Terminal\PipeCodes;
use Carrier\Terminal\Terminal;
use DateTimeImmutable;
use Tempest\Database\Direction;

/** The oneliner wall: the latest lines, and a chance to add one. */
final class Oneliners extends Module
{
    protected string $activity = 'Reading oneliners';

    public function __construct(private readonly BoardConfig $board)
    {
    }

    public function handle(Session $session, Terminal $terminal, bool $ask = true): void
    {
        $screen = $this->header($terminal, $session, 'Oneliners', 'oneliners');
        $view = $screen?->view('TL1');
        $limit = $this->board->oneliners;
        $lines = array_reverse(Oneliner::select()->orderBy('id', Direction::DESC)->limit($limit)->all());
        $row = $view?->row ?? null;

        if ($lines === []) {
            $terminal->writeln('|08  The wall is empty. Be the first!');
        }

        foreach ($lines as $i => $line) {
            $text = sprintf('|08%s |11%s |07%s', $line->createdAt->format('m/d'), Fmt::cell($line->handle, 14), PipeCodes::escape($line->text));

            if ($row !== null) {
                $terminal->gotoXY($view->col, $row + $i)->write($text);
            } else {
                $terminal->writeln('  ' . $text);
            }
        }

        if ($row !== null) {
            $terminal->gotoXY(1, $row + max($limit, count($lines)) + 1);
        }

        if (! $ask || ! $session->can('SL20')) {
            $terminal->writeln()->pause();

            return;
        }

        if (! $terminal->confirm("\r\n|07Add a oneliner?", false)) {
            return;
        }

        $max = $this->board->onelinerLength;
        $text = trim((string) $terminal->ask('|03» |15', $max, escapable: true));
        $terminal->writeln();

        if ($text === '') {
            return;
        }

        Oneliner::create(userId: $session->user()->key(), handle: $session->handle(), text: $text, createdAt: new DateTimeImmutable());
        Activity::mark($session, 'O');
        $terminal->writeln('|10Added to the wall.|07');
        \Amp\delay(0.6);
    }
}
