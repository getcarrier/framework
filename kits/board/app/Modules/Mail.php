<?php

declare(strict_types=1);

namespace App\Modules;

use App\Models\Mail as Letter;
use Carrier\Auth\User;
use DateTimeImmutable;
use App\Support\Activity;
use App\Support\Fmt;
use Carrier\Menu\Module;
use Carrier\Session\NodeMessage;
use Carrier\Session\Session;
use Carrier\Terminal\KeyCode;
use Carrier\Terminal\PipeCodes;
use Carrier\Terminal\Terminal;
use Carrier\Terminal\Widgets\Pager;
use Carrier\Terminal\Widgets\Picker;

/** Private e-mail between users. */
final class Mail extends Module
{
    protected string $activity = 'Reading e-mail';

    public function handle(Session $session, Terminal $terminal, bool $unreadOnly = false, ?string $to = null): void
    {
        $userId = $session->user()->key();

        if ($to !== null) {
            self::write($session, $to);

            return;
        }

        while (true) {
            $letters = Letter::inbox($userId);
            $unread = array_values(array_filter($letters, static fn (Letter $l) => $l->readAt === null));

            if ($unreadOnly) {
                foreach (array_reverse($unread) as $letter) {
                    if (! $this->read($session, $terminal, $letter)) {
                        break;
                    }
                }

                return;
            }

            $this->header($terminal, $session, 'E-mail · ' . count($letters) . ' letters, ' . count($unread) . ' unread', 'mail');
            $terminal->writeln('|08    From                Subject                                  Date');

            if ($letters === []) {
                $terminal->writeln("\r\n|07  Your mailbox is empty.");
                $terminal->gotoXY(1, $terminal->info->rows)->write('|08 |07W|08 write  |07Q|08 quit ');
                $choice = $terminal->hotkey('WQ', escapable: true);
            } else {
                $rows = array_map(static fn (Letter $l) => sprintf(
                    ' %s |11%s |15%s |08%s',
                    $l->readAt === null ? '|14●' : '|08·',
                    Fmt::cell($l->fromName, 19),
                    Fmt::cell($l->subject, 40),
                    $l->createdAt->format('m/d H:i'),
                ), $letters);
                $terminal->gotoXY(1, $terminal->info->rows)->write('|08 Enter read  |07W|08 write  |07D|08 delete  |07Q|08 quit ');
                $picker = new Picker($terminal, $rows, 5, $terminal->info->rows - 6);
                $picked = $picker->run(['W', 'D']);

                if (is_int($picked)) {
                    $this->read($session, $terminal, $letters[$picked]);
                    continue;
                }

                $choice = $picked?->upper();

                if ($choice === 'D') {
                    $letter = $letters[$picker->selected];
                    $terminal->gotoXY(1, $terminal->info->rows)->clearEol();

                    if ($terminal->confirm('|12Delete "' . PipeCodes::escape($letter->subject) . '"?', false)) {
                        $letter->deletedByRecipient = true;
                        $letter->save();
                    }

                    continue;
                }
            }

            if ($choice === 'W') {
                $recipient = trim((string) $terminal->gotoXY(1, $terminal->info->rows)->clearEol()->ask('|03Write to |08» |15', 24, escapable: true));

                if ($recipient !== '') {
                    self::write($session, $recipient);
                }

                continue;
            }

            if ($choice === null || $choice === 'Q') {
                return;
            }
        }
    }

    /** @return bool false when the caller quit */
    private function read(Session $session, Terminal $terminal, Letter $letter): bool
    {
        if ($letter->readAt === null) {
            $letter->readAt = new DateTimeImmutable();
            $letter->save();
        }

        $terminal->cls();
        $terminal->writeln('|00|23 Private mail ' . str_repeat(' ', max(0, min(80, $terminal->info->cols) - 15)) . '|07|16');
        $terminal->writeln(' |03From |11' . PipeCodes::escape($letter->fromName) . '   |03Sent |07' . $letter->createdAt->format('D M j Y H:i'));
        $terminal->writeln(' |03Subj |15' . PipeCodes::escape($letter->subject));
        $terminal->writeln(Fmt::rule(min(79, $terminal->info->cols - 1)));

        $lines = array_map(
            static fn (string $l) => (preg_match('/^\s*>/', $l) ? '|03' : '|07') . PipeCodes::escape($l),
            Pager::wrap($letter->body, min(79, $terminal->info->cols - 1)),
        );
        Pager::show($terminal, $lines, 5, pauseAtEnd: false);

        $terminal->write("\r\n|08[|15R|08]eply [|15D|08]elete [|15N|08]ext [|15Q|08]uit » ");

        while (true) {
            $key = $terminal->readKey();

            if ($key === null) {
                continue;
            }

            if ($key->isChar('R') && $letter->fromUserId !== null) {
                $sender = User::get($letter->fromUserId);

                if ($sender !== null) {
                    self::write($session, $sender->handle, $letter);
                }

                return true;
            }

            if ($key->isChar('D')) {
                $letter->deletedByRecipient = true;
                $letter->save();
                $terminal->writeln('|12Deleted.|07');
                \Amp\delay(0.5);

                return true;
            }

            if ($key->isChar('N') || $key->is(KeyCode::Enter)) {
                return true;
            }

            if ($key->isChar('Q') || $key->is(KeyCode::Escape)) {
                return false;
            }
        }
    }

    public static function write(Session $session, string $to, ?Letter $replyTo = null): bool
    {
        $terminal = $session->terminal;
        $recipient = User::findByHandle($to);

        if ($recipient === null) {
            $terminal->writeln("\r\n|12No user named " . PipeCodes::escape($to) . '.|07')->pause();

            return false;
        }

        $composed = MessagePost::compose(
            $session,
            'Private mail to ' . $recipient->handle,
            to: $recipient->handle,
            subject: $replyTo !== null ? 'Re: ' . preg_replace('/^(re:\s*)+/i', '', $replyTo->subject) : '',
            quote: $replyTo !== null ? Pager::wrap($replyTo->body, 75) : [],
            askTo: false,
        );

        if ($composed === null) {
            return false;
        }

        Letter::create(
            fromUserId: $session->user()->key(),
            fromName: $session->handle(),
            toUserId: $recipient->key(),
            replyToId: $replyTo !== null ? (int) $replyTo->id->value : null,
            subject: $composed['subject'],
            body: $composed['body'],
            createdAt: new DateTimeImmutable(),
        );

        Activity::mark($session, 'M');

        if (($online = $session->nodes->findUser($recipient->key())) !== null && $online !== $session) {
            $online->notify(new NodeMessage('You have new mail from ' . $session->handle() . ': ' . $composed['subject'], 'Mail'));
        }

        $terminal->writeln("\r\n|10Sent to " . PipeCodes::escape($recipient->handle) . '.|07');
        \Amp\delay(0.7);

        return true;
    }
}
