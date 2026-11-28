<?php

declare(strict_types=1);

namespace App\Modules;

use App\Models\Message;
use App\Models\MessageArea;
use App\Models\MessagePointer;
use App\Support\Fmt;
use Carrier\Menu\Module;
use Carrier\Menu\ModuleRunner;
use Carrier\Session\Session;
use Carrier\Terminal\KeyCode;
use Carrier\Terminal\PipeCodes;
use Carrier\Terminal\Terminal;
use Carrier\Terminal\Widgets\Pager;
use Carrier\Terminal\Widgets\Picker;

/** Message list and reader for one area, with last-read pointers. */
final class MessageReader extends Module
{
    protected string $activity = 'Reading messages';

    public function __construct(private readonly ModuleRunner $modules)
    {
    }

    public function handle(Session $session, Terminal $terminal, ?int $areaId = null, bool $newOnly = false): void
    {
        $area = $areaId !== null ? MessageArea::get($areaId) : AreaSelect::current($session);

        if ($area === null || ! $session->can($area->acsRead)) {
            return;
        }

        $session->data['area_id'] = $area->key();
        $session->activity = 'Reading ' . $area->name;
        $userId = $session->user()->key();

        while (true) {
            $messages = Message::select()->where('areaId = ?', $area->key())->orderBy('id')->all();
            $lastRead = MessagePointer::lastRead($userId, $area->key());

            if ($messages === []) {
                $this->header($terminal, $session, $area->name);
                $terminal->writeln('|07  No messages here yet.');

                if ($session->can($area->acsWrite) && $terminal->confirm("\r\n|07  Start the first thread?", true)) {
                    $this->modules->run(MessagePost::class, $session, ['areaId' => $area->key()]);
                    continue;
                }

                return;
            }

            $firstNew = array_find_key($messages, static fn (Message $m) => $m->id->value > $lastRead) ?? false;

            if ($newOnly) {
                if ($firstNew === false) {
                    return;
                }

                $this->read($session, $terminal, $area, $messages, (int) $firstNew);

                return;
            }

            $conference = AreaSelect::conferences()[$area->conferenceId] ?? null;
            $this->header($terminal, $session, ($conference?->name ?? '') . ' » ' . $area->name);
            $terminal->writeln('|08     #  From              To                Subject                    Date');
            $rows = array_map(static fn (Message $m, int $i) => sprintf(
                '%s%5d  |11%s |03%s |15%s |08%s',
                $m->id->value > $lastRead ? '|14*' : ' ',
                $i + 1,
                Fmt::cell($m->fromName, 17),
                Fmt::cell($m->toName, 17),
                Fmt::cell(($m->replyToId ? 'Re: ' : '') . ltrim(preg_replace('/^(re:\s*)+/i', '', $m->subject) ?? ''), 26),
                $m->createdAt->format('m/d/y'),
            ), $messages, array_keys($messages));

            $terminal->gotoXY(1, $terminal->info->rows)->write('|08 Enter read  |07P|08 post  |07Q|08 quit  |14*|08 new');
            $picked = (new Picker($terminal, $rows, 5, $terminal->info->rows - 6, selected: $firstNew === false ? count($rows) - 1 : (int) $firstNew))
                ->run(['P']);

            if ($picked === null) {
                return;
            }

            if (! is_int($picked)) {
                $this->modules->run(MessagePost::class, $session, ['areaId' => $area->key()]);
                continue;
            }

            $this->read($session, $terminal, $area, $messages, $picked);
        }
    }

    /** @param list<Message> $messages */
    private function read(Session $session, Terminal $terminal, MessageArea $area, array $messages, int $index): void
    {
        $userId = $session->user()->key();

        while (isset($messages[$index])) {
            $message = $messages[$index];
            MessagePointer::mark($userId, $area->key(), (int) $message->id->value);
            $lines = Pager::wrap($message->body, min(79, $terminal->info->cols - 1));
            $offset = 0;
            $bodyRows = max(4, $terminal->info->rows - 8);

            while (true) {
                $this->draw($terminal, $area, $message, $index, count($messages), $lines, $offset, $bodyRows);
                $key = $terminal->readKey();

                if ($key === null) {
                    continue;
                }

                if (($key->is(KeyCode::Down) || $key->isChar(' ') || $key->is(KeyCode::PageDown)) && $offset + $bodyRows < count($lines)) {
                    $offset = $key->is(KeyCode::Down) ? $offset + 1 : min(count($lines) - $bodyRows, $offset + $bodyRows);
                    continue;
                }

                if (($key->is(KeyCode::Up) || $key->is(KeyCode::PageUp)) && $offset > 0) {
                    $offset = $key->is(KeyCode::Up) ? $offset - 1 : max(0, $offset - $bodyRows);
                    continue;
                }

                if ($key->isChar('N') || $key->is(KeyCode::Right) || $key->is(KeyCode::Enter) || $key->isChar(' ')) {
                    if (! isset($messages[$index + 1])) {
                        $terminal->gotoXY(1, $terminal->info->rows)->clearEol()->write('|14  That was the last message in ' . PipeCodes::escape($area->name) . '.|07');
                        \Amp\delay(0.9);

                        return;
                    }

                    $index++;
                    break;
                }

                if ($key->isChar('P') || $key->is(KeyCode::Left)) {
                    $index = max(0, $index - 1);
                    break;
                }

                if ($key->isChar('R') && $session->can($area->acsWrite)) {
                    $this->modules->run(MessagePost::class, $session, ['areaId' => $area->key(), 'replyTo' => (int) $message->id->value]);
                    break;
                }

                if ($key->isChar('Q') || $key->isChar('L') || $key->is(KeyCode::Escape)) {
                    return;
                }
            }
        }
    }

    /** @param list<string> $lines */
    private function draw(Terminal $terminal, MessageArea $area, Message $message, int $index, int $total, array $lines, int $offset, int $bodyRows): void
    {
        $width = min(80, $terminal->info->cols);
        $terminal->cls();
        $terminal->writeln('|00|23 ' . Fmt::cell($area->name, $width - 22) . sprintf(' |08msg |00%4d of %-4d ', $index + 1, $total) . '|07|16');
        $terminal->writeln(sprintf(' |03From |11%s |03Date |07%s', Fmt::cell($message->fromName, 30), $message->createdAt->format('D M j Y H:i')));
        $terminal->writeln(sprintf(' |03To   |15%s %s', Fmt::cell($message->toName, 30), $message->replyToId ? '|08(reply to #' . $message->replyToId . ')' : ''));
        $terminal->writeln(' |03Subj |15' . PipeCodes::escape($message->subject));
        $terminal->writeln(Fmt::rule($width - 1));

        foreach (array_slice($lines, $offset, $bodyRows) as $line) {
            $terminal->write(preg_match('/^\s*>/', $line) ? '|03' : '|07')->text($line)->writeln();
        }

        $more = $offset + $bodyRows < count($lines) ? '|14[more ↓]|08 ' : '';
        $terminal->gotoXY(1, $terminal->info->rows)->write(
            "|08{$more}[|15N|08]ext [|15P|08]rev [|15R|08]eply [|15L|08]ist [|15Q|08]uit  |07↑↓ scroll |08» ",
        );
    }
}
