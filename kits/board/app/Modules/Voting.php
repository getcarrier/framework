<?php

declare(strict_types=1);

namespace App\Modules;

use App\Models\Poll;
use App\Models\PollOption;
use App\Models\PollVote;
use App\Support\Activity;
use App\Support\Fmt;
use Carrier\Menu\Module;
use Carrier\Session\Session;
use Carrier\Terminal\PipeCodes;
use Carrier\Terminal\Terminal;
use Carrier\Terminal\Widgets\Picker;
use DateTimeImmutable;
use Tempest\Database\Direction;

/** The voting booth: one vote per caller per question; callers may add answers. */
final class Voting extends Module
{
    protected string $activity = 'In the voting booth';

    public function handle(Session $session, Terminal $terminal): void
    {
        while (true) {
            $polls = Poll::select()->orderBy('id', Direction::DESC)->all();
            $userId = $session->user()->key();
            $this->header($terminal, $session, 'Voting booth', 'voting');

            $rows = array_map(fn (Poll $p) => sprintf(
                '  %s |15%s |08%3d votes%s',
                $this->voteOf($p, $userId) !== null ? '|10✓' : '|14•',
                Fmt::cell($p->question, 56),
                PollVote::count()->where('pollId = ?', $p->id->value)->execute(),
                $p->isOpen() ? '' : ' |08(closed)',
            ), $polls);

            $canCreate = $session->can('SL50');
            $terminal->gotoXY(1, $terminal->info->rows)->write('|08 Enter vote/results' . ($canCreate ? '  |07N|08 new question' : '') . '  |07Q|08 quit ');

            if ($rows === []) {
                $terminal->gotoXY(1, 5)->writeln('|07  No questions yet.');
                $choice = $terminal->hotkey($canCreate ? 'NQ' : 'Q', escapable: true);

                if ($choice === 'N') {
                    $this->create($session, $terminal);
                    continue;
                }

                return;
            }

            $picked = (new Picker($terminal, $rows, 4, min(count($rows), $terminal->info->rows - 6)))->run($canCreate ? ['N'] : []);

            if ($picked === null) {
                return;
            }

            if (! is_int($picked)) {
                $this->create($session, $terminal);
                continue;
            }

            $this->poll($session, $terminal, $polls[$picked]);
        }
    }

    private function poll(Session $session, Terminal $terminal, Poll $poll): void
    {
        $userId = $session->user()->key();
        $voted = $this->voteOf($poll, $userId);
        $options = PollOption::select()->where('pollId = ?', $poll->id->value)->orderBy('id')->all();
        $counts = array_map(static fn (PollOption $o) => PollVote::count()->where('pollOptionId = ?', $o->id->value)->execute(), $options);
        $total = max(1, array_sum($counts));

        $this->header($terminal, $session, 'Voting booth');
        $terminal->writeln('  |15' . PipeCodes::escape($poll->question))->writeln();

        foreach ($options as $i => $option) {
            $mine = $voted?->pollOptionId === (int) $option->id->value ? ' |10◄ you' : '';
            $terminal->writeln(sprintf(
                '  |14%2d |07%s %s |15%3d%%%s',
                $i + 1,
                Fmt::cell($option->text, 34),
                Fmt::bar($counts[$i] / $total, 24),
                (int) round($counts[$i] / $total * 100),
                $mine,
            ));
        }

        if ($voted !== null || ! $poll->isOpen()) {
            $terminal->writeln()->pause();

            return;
        }

        $prompt = "\r\n|03Your vote |08(1-" . count($options) . ($poll->allowNewOptions ? ', A to add an answer' : '') . ', Enter to skip) » |15';
        $answer = strtoupper(trim((string) $terminal->ask($prompt, 3, escapable: true)));
        $terminal->writeln();

        if ($answer === 'A' && $poll->allowNewOptions) {
            $text = trim((string) $terminal->ask('|03New answer |08» |15', 72, escapable: true));
            $terminal->writeln();

            if ($text === '') {
                return;
            }

            $option = PollOption::create(pollId: (int) $poll->id->value, text: $text);
        } elseif (ctype_digit($answer) && isset($options[(int) $answer - 1])) {
            $option = $options[(int) $answer - 1];
        } else {
            return;
        }

        PollVote::create(pollId: (int) $poll->id->value, pollOptionId: (int) $option->id->value, userId: $userId, createdAt: new DateTimeImmutable());
        Activity::mark($session, 'V');
        $terminal->writeln('|10Vote counted.|07');
        \Amp\delay(0.6);
        $this->poll($session, $terminal, $poll);
    }

    private function voteOf(Poll $poll, int $userId): ?PollVote
    {
        return PollVote::select()->where('pollId = ? AND userId = ?', $poll->id->value, $userId)->first();
    }

    private function create(Session $session, Terminal $terminal): void
    {
        $terminal->cls();
        $question = trim((string) $terminal->ask("\r\n|03Question |08» |15", 120, escapable: true));

        if ($question === '') {
            return;
        }

        $answers = [];
        $terminal->writeln("\r\n|08Answers, one per line. Empty line when done.|07");

        while (count($answers) < 12) {
            $answer = trim((string) $terminal->ask(sprintf("\r\n|14%2d |08» |15", count($answers) + 1), 72));

            if ($answer === '') {
                break;
            }

            $answers[] = $answer;
        }

        if (count($answers) < 2) {
            $terminal->writeln("\r\n|12A question needs at least two answers.|07")->pause();

            return;
        }

        $poll = Poll::create(userId: $session->user()->key(), question: $question, allowNewOptions: true, createdAt: new DateTimeImmutable());

        foreach ($answers as $text) {
            PollOption::create(pollId: (int) $poll->id->value, text: $text);
        }

        $terminal->writeln("\r\n|10Question added.|07");
        \Amp\delay(0.6);
    }
}
