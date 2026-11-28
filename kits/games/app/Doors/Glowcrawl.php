<?php

declare(strict_types=1);

namespace App\Doors;

use Carrier\Door\Door;
use Carrier\Session\Session;
use Carrier\Terminal\Ansi;
use Carrier\Terminal\KeyCode;
use Carrier\Terminal\PipeCodes;
use Carrier\Terminal\Terminal;

/**
 * Glowcrawl: a small turn-based dungeon crawl. Arrows/WASD/HJKL move and attack,
 * > descends, Q quits. Only cells that change are redrawn, so it is playable at 2400 baud.
 */
#[Door(
    'glowcrawl',
    title: 'Glowcrawl',
    description: 'Descend the phosphor caves. Gold, ghouls, glory.',
    acs: 'SL20',
    order: 1,
)]
final class Glowcrawl extends DoorGame
{
    private const int W = 60;
    private const int H = 18;
    private const int TOP = 3;
    private const int LEFT = 2;
    private const int LIGHT = 6;

    /** name, glyph, colour, min depth, hp, attack, xp */
    private const array BESTIARY = [
        ['cave rat', 'r', '|06', 1, 3, 1, 2],
        ['glow worm', 'w', '|10', 1, 4, 1, 2],
        ['bone ghoul', 'g', '|07', 2, 7, 2, 4],
        ['shade', 's', '|13', 3, 9, 3, 6],
        ['phosphor golem', 'G', '|11', 4, 15, 4, 10],
        ['neon wyrm', 'W', '|12', 6, 24, 6, 18],
    ];

    /** @var list<list<string>> '#' wall, '.' floor */
    private array $map = [];

    /** @var array<string, bool> */
    private array $seen = [];

    /** @var list<array{x: int, y: int, hp: int, type: array}> */
    private array $monsters = [];

    /** @var array<string, string> "x,y" => '$' or '!' */
    private array $items = [];

    /** @var array<string, string> what is on screen, "x,y" => pipe colour . glyph */
    private array $frame = [];

    /** @var list<string> */
    private array $log = [];

    private int $px = 0;
    private int $py = 0;
    private int $stairsX = 0;
    private int $stairsY = 0;
    private int $depth = 1;
    private int $hp = 20;
    private int $maxHp = 20;
    private int $attack = 2;
    private int $level = 1;
    private int $xp = 0;
    private int $gold = 0;
    private int $kills = 0;

    protected function key(): string
    {
        return 'glowcrawl';
    }

    protected function title(): string
    {
        return 'Glowcrawl';
    }

    public function handle(Session $session, Terminal $terminal): void
    {
        if ($this->needsScreen($terminal)) {
            return;
        }

        if (! $this->intro($session, $terminal)) {
            return;
        }

        $this->generate();
        $this->redrawAll($terminal);
        $this->say('You descend into the glowing caves. Find the |15>|07 to go deeper.');
        $terminal->hideCursor();

        try {
            while ($this->hp > 0) {
                $this->render($terminal);
                $key = $terminal->readKey();

                if ($key === null) {
                    continue;
                }

                [$dx, $dy] = match (true) {
                    $key->is(KeyCode::Up) || $key->isChar('w') || $key->isChar('k') => [0, -1],
                    $key->is(KeyCode::Down) || $key->isChar('s') || $key->isChar('j') => [0, 1],
                    $key->is(KeyCode::Left) || $key->isChar('a') || $key->isChar('h') => [-1, 0],
                    $key->is(KeyCode::Right) || $key->isChar('d') || $key->isChar('l') => [1, 0],
                    default => [0, 0],
                };

                if ($key->isChar('q') || $key->is(KeyCode::Escape)) {
                    $terminal->gotoXY(1, 23)->clearEol();

                    if ($terminal->confirm('|14Leave the caves with your loot?', false)) {
                        break;
                    }

                    $this->redrawAll($terminal);
                    continue;
                }

                if ($key->isChar('>')) {
                    if ($this->px === $this->stairsX && $this->py === $this->stairsY) {
                        $this->depth++;
                        $this->generate();
                        $this->redrawAll($terminal);
                        $this->say("You climb down to depth |15{$this->depth}|07. The glow grows stronger.");
                    } else {
                        $this->say('There are no stairs here.');
                    }

                    continue;
                }

                if ($key->isChar('.') || $key->isChar(' ')) {
                    $this->monstersAct();
                    continue;
                }

                if ($dx !== 0 || $dy !== 0) {
                    $this->move($dx, $dy);
                    $this->monstersAct();
                }
            }
        } finally {
            $terminal->showCursor()->reset();
        }

        $this->finish($session, $terminal);
    }

    private function intro(Session $session, Terminal $terminal): bool
    {
        $terminal->cls();
        $terminal->writeln('|11   ▄████ ██▓     ▒█████   █     █░ ▄████▄   ██▀███   ▄▄▄       █     █░ ██▓    ');
        $terminal->writeln('|03  ██▒ ▀█▒▓██▒    ▒██▒  ██▒▓█░ █ ░█░▒██▀ ▀█  ▓██ ▒ ██▒▒████▄    ▓█░ █ ░█░▓██▒    ');
        $terminal->writeln('|11 ▒██░▄▄▄░▒██░    ▒██░  ██▒▒█░ █ ░█ ▒▓█    ▄ ▓██ ░▄█ ▒▒██  ▀█▄  ▒█░ █ ░█ ▒██░    ');
        $terminal->writeln('|03 ░▓█  ██▓▒██░    ▒██   ██░░█░ █ ░█ ▒▓▓▄ ▄██▒▒██▀▀█▄  ░██▄▄▄▄██ ░█░ █ ░█ ▒██░    ');
        $terminal->writeln('|09 ░▒▓███▀▒░██████▒░ ████▓▒░░░██▒██▓ ▒ ▓███▀ ░░██▓ ▒██▒ ▓█   ▓██▒░░██▒██▓ ░██████▒');
        $terminal->writeln('|01  ░▒   ▒ ░ ▒░▓  ░░ ▒░▒░▒░ ░ ▓░▒ ▒  ░ ░▒ ▒  ░░ ▒▓ ░▒▓░ ▒▒   ▓▒█░░ ▓░▒ ▒  ░ ▒░▓  ░');
        $terminal->writeln()->writeln('|07  Deep under the board lie caves lit by phosphor moss. Grab the |14$|07 gold,');
        $terminal->writeln('|07  drink the |13!|07 potions, avoid getting eaten. Bump monsters to fight them.');
        $terminal->writeln('|07  Move with |15arrows|07, |15WASD|07 or |15HJKL|07. |15>|07 takes the stairs, |15.|07 waits, |15Q|07 quits.');
        $this->hallOfFame($session, $terminal);
        $terminal->write("\r\n|07  |15Enter|07 to descend, |15Q|07 to leave » ");

        return $terminal->hotkey("\rQ") === "\r";
    }

    // ---------------------------------------------------------------- world

    private function generate(): void
    {
        $this->map = array_fill(0, self::H, array_fill(0, self::W, '#'));
        $this->seen = [];
        $this->items = [];
        $this->monsters = [];
        $rooms = [];

        for ($tries = 0; $tries < 200 && count($rooms) < 8; $tries++) {
            $w = random_int(5, 13);
            $h = random_int(3, 6);
            $x = random_int(1, self::W - $w - 2);
            $y = random_int(1, self::H - $h - 2);

            foreach ($rooms as [$rx, $ry, $rw, $rh]) {
                if ($x < $rx + $rw + 1 && $x + $w + 1 > $rx && $y < $ry + $rh + 1 && $y + $h + 1 > $ry) {
                    continue 2;
                }
            }

            $rooms[] = [$x, $y, $w, $h];

            for ($yy = $y; $yy < $y + $h; $yy++) {
                for ($xx = $x; $xx < $x + $w; $xx++) {
                    $this->map[$yy][$xx] = '.';
                }
            }
        }

        usort($rooms, static fn (array $a, array $b) => $a[0] <=> $b[0]);

        for ($i = 1; $i < count($rooms); $i++) {
            [$ax, $ay] = $this->center($rooms[$i - 1]);
            [$bx, $by] = $this->center($rooms[$i]);

            for ($x = min($ax, $bx); $x <= max($ax, $bx); $x++) {
                $this->map[$ay][$x] = '.';
            }

            for ($y = min($ay, $by); $y <= max($ay, $by); $y++) {
                $this->map[$y][$bx] = '.';
            }
        }

        [$this->px, $this->py] = $this->center($rooms[0]);
        [$this->stairsX, $this->stairsY] = $this->center($rooms[count($rooms) - 1]);

        $types = array_values(array_filter(self::BESTIARY, fn (array $t) => $t[3] <= $this->depth));

        for ($i = 0; $i < 2 + $this->depth; $i++) {
            [$x, $y] = $this->randomFloor($rooms, skipFirst: true);
            $type = $types[array_rand($types)];
            $this->monsters[] = ['x' => $x, 'y' => $y, 'hp' => $type[4] + intdiv($this->depth, 2), 'type' => $type];
        }

        for ($i = 0; $i < random_int(3, 6); $i++) {
            [$x, $y] = $this->randomFloor($rooms);
            $this->items["{$x},{$y}"] = '$';
        }

        for ($i = 0; $i < random_int(1, 2); $i++) {
            [$x, $y] = $this->randomFloor($rooms, skipFirst: true);
            $this->items["{$x},{$y}"] = '!';
        }

        $this->reveal();
    }

    /** @return array{int, int} */
    private function center(array $room): array
    {
        return [$room[0] + intdiv($room[2], 2), $room[1] + intdiv($room[3], 2)];
    }

    /** @return array{int, int} */
    private function randomFloor(array $rooms, bool $skipFirst = false): array
    {
        for ($tries = 0; $tries < 100; $tries++) {
            $room = $rooms[random_int($skipFirst && count($rooms) > 1 ? 1 : 0, count($rooms) - 1)];
            $x = random_int($room[0], $room[0] + $room[2] - 1);
            $y = random_int($room[1], $room[1] + $room[3] - 1);

            if (($x !== $this->px || $y !== $this->py) && ($x !== $this->stairsX || $y !== $this->stairsY) && $this->monsterAt($x, $y) === null && ! isset($this->items["{$x},{$y}"])) {
                return [$x, $y];
            }
        }

        return [$this->stairsX, $this->stairsY];
    }

    private function monsterAt(int $x, int $y): ?int
    {
        foreach ($this->monsters as $i => $m) {
            if ($m['x'] === $x && $m['y'] === $y) {
                return $i;
            }
        }

        return null;
    }

    private function reveal(): void
    {
        for ($y = max(0, $this->py - self::LIGHT); $y <= min(self::H - 1, $this->py + self::LIGHT); $y++) {
            for ($x = max(0, $this->px - self::LIGHT); $x <= min(self::W - 1, $this->px + self::LIGHT); $x++) {
                if ($this->lit($x, $y)) {
                    $this->seen["{$x},{$y}"] = true;
                }
            }
        }
    }

    private function lit(int $x, int $y): bool
    {
        return (($x - $this->px) ** 2) + (($y - $this->py) ** 2) * 2.5 <= self::LIGHT ** 2;
    }

    // --------------------------------------------------------------- turns

    private function move(int $dx, int $dy): void
    {
        $x = $this->px + $dx;
        $y = $this->py + $dy;

        if (($this->map[$y][$x] ?? '#') === '#') {
            return;
        }

        $target = $this->monsterAt($x, $y);

        if ($target !== null) {
            $this->fight($target);

            return;
        }

        $this->px = $x;
        $this->py = $y;
        $key = "{$x},{$y}";

        if (($this->items[$key] ?? null) === '$') {
            $found = random_int(5, 15) * $this->depth;
            $this->gold += $found;
            unset($this->items[$key]);
            $this->say("You scoop up |14{$found}|07 gold.");
        } elseif (($this->items[$key] ?? null) === '!') {
            $heal = random_int(6, 12);
            $this->hp = min($this->maxHp, $this->hp + $heal);
            unset($this->items[$key]);
            $this->say("The potion fizzes. You heal |10{$heal}|07.");
        } elseif ($x === $this->stairsX && $y === $this->stairsY) {
            $this->say('Stairs lead down. Press |15>|07 to descend.');
        }

        $this->reveal();
    }

    private function fight(int $index): void
    {
        $monster = &$this->monsters[$index];
        $damage = random_int(1, $this->attack + $this->level);
        $monster['hp'] -= $damage;
        $name = $monster['type'][0];

        if ($monster['hp'] > 0) {
            $this->say("You hit the {$name} for |15{$damage}|07.");

            return;
        }

        $this->say("You slay the |12{$name}|07!");
        $this->xp += $monster['type'][6];
        $this->kills++;
        array_splice($this->monsters, $index, 1);

        if ($this->xp >= $this->level * 10) {
            $this->xp -= $this->level * 10;
            $this->level++;
            $this->maxHp += 5;
            $this->hp = $this->maxHp;
            $this->attack++;
            $this->say("|14You feel stronger! Level {$this->level}.|07");
        }
    }

    private function monstersAct(): void
    {
        foreach ($this->monsters as &$monster) {
            $dx = $this->px - $monster['x'];
            $dy = $this->py - $monster['y'];

            if (abs($dx) + abs($dy) === 1) {
                $damage = random_int(0, $monster['type'][5]);
                $this->hp -= $damage;
                $this->say($damage > 0 ? "The {$monster['type'][0]} bites you for |12{$damage}|07." : "The {$monster['type'][0]} misses.");
                continue;
            }

            if (abs($dx) + abs($dy) > 9 || random_int(1, 5) === 1) {
                continue;
            }

            $steps = abs($dx) > abs($dy) ? [[$dx <=> 0, 0], [0, $dy <=> 0]] : [[0, $dy <=> 0], [$dx <=> 0, 0]];

            foreach ($steps as [$sx, $sy]) {
                $nx = $monster['x'] + $sx;
                $ny = $monster['y'] + $sy;

                if (($sx !== 0 || $sy !== 0) && ($this->map[$ny][$nx] ?? '#') === '.' && $this->monsterAt($nx, $ny) === null && ($nx !== $this->px || $ny !== $this->py)) {
                    $monster['x'] = $nx;
                    $monster['y'] = $ny;
                    break;
                }
            }
        }
    }

    private function say(string $message): void
    {
        $this->log[] = $message;
        $this->log = array_slice($this->log, -2);
    }

    // -------------------------------------------------------------- display

    private function redrawAll(Terminal $terminal): void
    {
        $this->frame = [];
        $terminal->cls()->write('|00|23 GLOWCRAWL ' . str_repeat(' ', 69) . '|07|16');
    }

    private function render(Terminal $terminal): void
    {
        $out = '';

        for ($y = 0; $y < self::H; $y++) {
            for ($x = 0; $x < self::W; $x++) {
                $cell = $this->cell($x, $y);
                $key = "{$x},{$y}";

                if (($this->frame[$key] ?? null) !== $cell) {
                    $this->frame[$key] = $cell;
                    $out .= Ansi::goto(self::LEFT + $x, self::TOP + $y) . $cell;
                }
            }
        }

        if ($out !== '') {
            $terminal->write($out);
        }

        $bar = (int) round(max(0, $this->hp) / $this->maxHp * 20);
        $hpColor = $this->hp * 3 < $this->maxHp ? '|12' : ($this->hp * 3 < $this->maxHp * 2 ? '|14' : '|10');
        $terminal->gotoXY(1, 21)->write(sprintf(
            ' |07HP %s%s|08%s |15%3d/%-3d  |07Depth |15%-2d |07Lvl |15%-2d |07Gold |14%-6d |07Kills |15%d',
            $hpColor, str_repeat('█', $bar), str_repeat('░', 20 - $bar), max(0, $this->hp), $this->maxHp, $this->depth, $this->level, $this->gold, $this->kills,
        ))->clearEol();

        foreach ([22, 23] as $i => $row) {
            $terminal->gotoXY(2, $row)->clearEol()->write('|07' . ($this->log[$i] ?? ''));
        }
    }

    private function cell(int $x, int $y): string
    {
        $key = "{$x},{$y}";
        $lit = $this->lit($x, $y);

        if ($x === $this->px && $y === $this->py) {
            return '|14@';
        }

        if (! isset($this->seen[$key])) {
            return '|00 ';
        }

        if ($lit && ($m = $this->monsterAt($x, $y)) !== null) {
            return $this->monsters[$m]['type'][2] . $this->monsters[$m]['type'][1];
        }

        if ($x === $this->stairsX && $y === $this->stairsY) {
            return '|15>';
        }

        if (isset($this->items[$key])) {
            return ($this->items[$key] === '$' ? '|14' : '|13') . $this->items[$key];
        }

        if ($this->map[$y][$x] === '#') {
            return ($lit ? '|03' : '|01') . "\u{2593}";
        }

        return ($lit ? '|02' : '|08') . "\u{00B7}";
    }

    private function finish(Session $session, Terminal $terminal): void
    {
        $score = $this->gold + ($this->depth - 1) * 100 + $this->kills * 10;
        $dead = $this->hp <= 0;
        $terminal->cls()->writeln();

        if ($dead) {
            $terminal->writeln('|08            ___________');
            $terminal->writeln('|08           /           \\');
            $terminal->writeln('|08          /    R.I.P.   \\');
            $terminal->writeln('|08          |  |15' . PipeCodes::escape(PipeCodes::pad($session->handle(), 'C', 11)) . '|08  |');
            $terminal->writeln('|08          |  |07depth ' . str_pad((string) $this->depth, 5) . '|08  |');
            $terminal->writeln('|02        ~~|08|_____________|' . '|02~~~');
            $terminal->writeln("\r\n|07  " . PipeCodes::escape(end($this->log) ?: 'You died.'));
        } else {
            $terminal->writeln('|10  You climb back to the surface, blinking, pockets heavy.');
        }

        $terminal->writeln("\r\n|07  Score: |15" . number_format($score) . "|07  (gold {$this->gold}, depth {$this->depth}, {$this->kills} kills)");
        $rank = $this->recordScore($session, $score, ['depth' => $this->depth, 'kills' => $this->kills, 'died' => $dead]);
        $this->hallOfFame($session, $terminal, $rank);
        $terminal->pause();
    }
}
