<?php

declare(strict_types=1);

namespace App\Doors;

use App\Models\DoorState;
use Carrier\Door\Door;
use Carrier\Session\Session;
use Carrier\Terminal\Terminal;

/**
 * Hi-Lo: bet credits on whether the next card is higher or lower. Credits persist between
 * calls (door_states), and broke players get a fresh stake once a day.
 */
#[Door(
    'hilo',
    title: 'Hi-Lo Casino',
    description: 'Bet your credits on the next card.',
    order: 3,
)]
final class HiLo extends DoorGame
{
    private const array RANKS = ['2', '3', '4', '5', '6', '7', '8', '9', '10', 'J', 'Q', 'K', 'A'];
    private const array SUITS = [['♠', '|15'], ['♥', '|12'], ['♦', '|12'], ['♣', '|15']];
    private const int STAKE = 100;

    protected function key(): string
    {
        return 'hilo';
    }

    protected function title(): string
    {
        return 'Hi-Lo Casino';
    }

    public function handle(Session $session, Terminal $terminal): void
    {
        $userId = $session->user()->key();
        $state = DoorState::fetch('hilo', $userId) ?? ['credits' => self::STAKE, 'best' => self::STAKE, 'refilled' => date('Y-m-d')];

        if ($state['credits'] <= 0 && $state['refilled'] !== date('Y-m-d')) {
            $state['credits'] = self::STAKE;
            $state['refilled'] = date('Y-m-d');
        }

        $card = $this->draw();

        while (true) {
            $terminal->cls()->writeln("\r\n|14  ♠ ♥ HI-LO CASINO ♦ ♣|07\r\n");
            $terminal->writeln(sprintf('|07  Credits |14%d|07   Best |15%d', $state['credits'], $state['best']));

            if ($state['credits'] <= 0) {
                $terminal->writeln("\r\n|12  You're broke. |07The house spots you " . self::STAKE . ' credits tomorrow.');
                break;
            }

            $this->showCards($terminal, [$card]);
            $bet = (int) $terminal->ask(sprintf("\r\n|03  Bet |08(1-%d, Enter quits) » |15", $state['credits']), 6, allow: '0-9');

            if ($bet <= 0) {
                break;
            }

            $bet = min($bet, $state['credits']);
            $terminal->write("\r\n|03  |15H|07igher or |15L|07ower? » ");
            $guess = $terminal->hotkey('HL');
            $next = $this->draw();
            $this->showCards($terminal, [$card, $next]);

            $outcome = $next[0] <=> $card[0];
            $won = ($guess === 'H' && $outcome > 0) || ($guess === 'L' && $outcome < 0);

            if ($outcome === 0) {
                $terminal->writeln("\r\n|14  A push. Nobody wins.|07");
            } elseif ($won) {
                $state['credits'] += $bet;
                $terminal->writeln("\r\n|10  You win {$bet}!|07");
            } else {
                $state['credits'] -= $bet;
                $terminal->writeln("\r\n|12  The house takes {$bet}.|07");
            }

            $state['best'] = max($state['best'], $state['credits']);
            DoorState::put('hilo', $userId, $state);
            $card = $next;
            $terminal->pause();
        }

        DoorState::put('hilo', $userId, $state);

        if ($state['best'] > self::STAKE) {
            $this->recordScore($session, (int) $state['best']);
        }

        $this->hallOfFame($session, $terminal);
        $terminal->pause();
    }

    /** @return array{int, int} rank index, suit index */
    private function draw(): array
    {
        return [random_int(0, 12), random_int(0, 3)];
    }

    /** @param list<array{int, int}> $cards */
    private function showCards(Terminal $terminal, array $cards): void
    {
        $lines = ['', '', '', '', ''];

        foreach ($cards as [$rank, $suit]) {
            [$glyph, $color] = self::SUITS[$suit];
            $label = str_pad(self::RANKS[$rank], 2);
            $lines[0] .= '  |07|23┌───────┐|16';
            $lines[1] .= "  |07|23│{$color}{$label}|00     |07│|16";
            $lines[2] .= "  |07|23│   {$color}{$glyph}   |07│|16";
            $lines[3] .= "  |07|23│     {$color}" . str_pad(self::RANKS[$rank], 2, ' ', STR_PAD_LEFT) . '|07│|16';
            $lines[4] .= '  |07|23└───────┘|16';
        }

        $terminal->writeln();

        foreach ($lines as $line) {
            $terminal->writeln($line . '|07');
        }
    }
}
