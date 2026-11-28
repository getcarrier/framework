<?php

declare(strict_types=1);

namespace App\Doors;

use Carrier\Door\Door;
use Carrier\Session\Session;
use Carrier\Terminal\Ansi;
use Carrier\Terminal\KeyCode;
use Carrier\Terminal\Terminal;

/** Real-time snake. Only the head, the tail and the food are redrawn each tick. */
#[Door(
    'viper',
    title: 'Viper',
    description: 'The snake game, at 2400 baud speeds.',
    order: 2,
)]
final class Viper extends DoorGame
{
    private const int W = 38;
    private const int H = 18;
    private const int LEFT = 21;
    private const int TOP = 4;

    protected function key(): string
    {
        return 'viper';
    }

    protected function title(): string
    {
        return 'Viper';
    }

    public function handle(Session $session, Terminal $terminal): void
    {
        if ($this->needsScreen($terminal)) {
            return;
        }

        while (true) {
            $terminal->cls()->writeln("\r\n|10   ▀▄ ▄▀ ▀█▀ █▀█ █▀▀ █▀█\r\n|02    █▀█  █  █▀▀ █▀▀ █▀▄\r\n|10     ▀  ▀▀▀ ▀   ▀▀▀ ▀ ▀");
            $terminal->writeln("\r\n|07   Eat the |12♦|07, don't bite yourself or the walls. Arrows or WASD steer.");
            $this->hallOfFame($session, $terminal);
            $terminal->write("\r\n|07   |15Enter|07 to play, |15Q|07 to quit » ");

            if ($terminal->hotkey("\rQ") !== "\r") {
                return;
            }

            $score = $this->play($terminal);
            $rank = $this->recordScore($session, $score);
            $terminal->gotoXY(self::LEFT + 8, self::TOP + 8)->write('|00|20  G A M E   O V E R  |07|16');
            $terminal->gotoXY(self::LEFT + 8, self::TOP + 9)->write(sprintf('|00|23  score %-6d rank %-3d |07|16', $score, $rank));
            \Amp\delay(1.5);
            $terminal->flushInput();
        }
    }

    private function play(Terminal $terminal): int
    {
        $terminal->cls()->hideCursor();
        $terminal->gotoXY(self::LEFT - 1, self::TOP - 1)->write('|02╔' . str_repeat('═', self::W) . '╗');

        for ($y = 0; $y < self::H; $y++) {
            $terminal->gotoXY(self::LEFT - 1, self::TOP + $y)->write('║' . str_repeat(' ', self::W) . '║');
        }

        $terminal->gotoXY(self::LEFT - 1, self::TOP + self::H)->write('╚' . str_repeat('═', self::W) . '╝');

        $snake = [[intdiv(self::W, 2), intdiv(self::H, 2)], [intdiv(self::W, 2) - 1, intdiv(self::H, 2)], [intdiv(self::W, 2) - 2, intdiv(self::H, 2)]];
        $direction = [1, 0];
        $grow = 0;
        $score = 0;
        $food = $this->placeFood($snake);
        $this->draw($terminal, $food, '|12♦');

        foreach ($snake as $i => $part) {
            $this->draw($terminal, $part, $i === 0 ? '|10█' : '|02█');
        }

        try {
            while (true) {
                $this->status($terminal, $score, count($snake));
                $tick = max(0.06, 0.16 - $score / 2000);
                $deadline = microtime(true) + $tick;
                $next = $direction;

                while (($left = $deadline - microtime(true)) > 0) {
                    $key = $terminal->readKey($left);

                    if ($key === null) {
                        break;
                    }

                    $wanted = match (true) {
                        $key->is(KeyCode::Up) || $key->isChar('w') => [0, -1],
                        $key->is(KeyCode::Down) || $key->isChar('s') => [0, 1],
                        $key->is(KeyCode::Left) || $key->isChar('a') => [-1, 0],
                        $key->is(KeyCode::Right) || $key->isChar('d') => [1, 0],
                        $key->isChar('q') || $key->is(KeyCode::Escape) => null,
                        default => $next,
                    };

                    if ($wanted === null) {
                        return $score;
                    }

                    if ($wanted[0] !== -$direction[0] || $wanted[1] !== -$direction[1]) {
                        $next = $wanted;
                    }
                }

                $direction = $next;
                $head = [$snake[0][0] + $direction[0], $snake[0][1] + $direction[1]];

                if ($head[0] < 0 || $head[0] >= self::W || $head[1] < 0 || $head[1] >= self::H || in_array($head, array_slice($snake, 0, -1), true)) {
                    $terminal->bell();

                    return $score;
                }

                $this->draw($terminal, $snake[0], '|02█');
                array_unshift($snake, $head);
                $this->draw($terminal, $head, '|10█');

                if ($head === $food) {
                    $score += 10 + intdiv(count($snake), 3);
                    $grow += 3;
                    $food = $this->placeFood($snake);
                    $this->draw($terminal, $food, '|12♦');
                }

                if ($grow > 0) {
                    $grow--;
                } else {
                    $tail = array_pop($snake);
                    $this->draw($terminal, $tail, ' ');
                }
            }
        } finally {
            $terminal->showCursor();
        }
    }

    /** @param array{int, int} $at */
    private function draw(Terminal $terminal, array $at, string $glyph): void
    {
        $terminal->write(Ansi::goto(self::LEFT + $at[0], self::TOP + $at[1]) . $glyph);
    }

    /** @param list<array{int, int}> $snake */
    private function placeFood(array $snake): array
    {
        do {
            $food = [random_int(0, self::W - 1), random_int(0, self::H - 1)];
        } while (in_array($food, $snake, true));

        return $food;
    }

    private function status(Terminal $terminal, int $score, int $length): void
    {
        $terminal->gotoXY(self::LEFT - 1, self::TOP - 2)->write(sprintf('|10VIPER  |07score |15%-6d |07length |15%-4d |08Q quits', $score, $length));
    }
}
