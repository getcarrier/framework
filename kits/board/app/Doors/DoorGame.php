<?php

declare(strict_types=1);

namespace App\Doors;

use App\Models\DoorScore;
use App\Support\Activity;
use App\Support\Fmt;
use Carrier\Menu\Module;
use Carrier\Session\Session;
use Carrier\Terminal\Terminal;
use DateTimeImmutable;

/** Base for native door games: score keeping and the hall of fame. */
abstract class DoorGame extends Module
{
    abstract protected function key(): string;

    abstract protected function title(): string;

    protected function recordScore(Session $session, int $score, array $meta = []): int
    {
        Activity::mark($session, 'D');

        DoorScore::create(
            door: $this->key(),
            userId: $session->user()->key(),
            handle: $session->handle(),
            score: $score,
            meta: $meta,
            createdAt: new DateTimeImmutable(),
        );

        return DoorScore::count()->where('door = ? AND score > ?', $this->key(), $score)->execute() + 1;
    }

    protected function hallOfFame(Session $session, Terminal $terminal, ?int $highlightRank = null): void
    {
        $terminal->writeln("\r\n|14  " . $this->title() . ' · Hall of Fame|07');
        $terminal->writeln(Fmt::rule(50));

        foreach (DoorScore::top($this->key()) as $i => $score) {
            $terminal->writeln(sprintf(
                '  %s%2d. |11%s |15%8s  |08%s',
                $highlightRank === $i + 1 ? '|14►' : ' ',
                $i + 1,
                Fmt::cell($score->handle, 18),
                number_format($score->score),
                $score->createdAt->format('Y-m-d'),
            ));
        }

        $terminal->writeln(Fmt::rule(50));
    }

    protected function needsScreen(Terminal $terminal, int $cols = 80, int $rows = 24): bool
    {
        if ($terminal->info->ansi && $terminal->info->cols >= $cols && $terminal->info->rows >= $rows) {
            return false;
        }

        $terminal->writeln("\r\n|12" . $this->title() . " needs an ANSI screen of at least {$cols}x{$rows}.|07")->pause();

        return true;
    }
}
