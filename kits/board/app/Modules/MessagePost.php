<?php

declare(strict_types=1);

namespace App\Modules;

use App\Models\Message;
use App\Models\MessageArea;
use App\Models\MessagePointer;
use App\Support\Activity;
use Carrier\Auth\User;
use Carrier\Menu\Module;
use Carrier\Session\NodeMessage;
use Carrier\Session\Session;
use Carrier\Terminal\PipeCodes;
use Carrier\Terminal\Terminal;
use Carrier\Terminal\Widgets\Editor;
use Carrier\Terminal\Widgets\Pager;
use DateTimeImmutable;

final class MessagePost extends Module
{
    protected string $activity = 'Writing a message';

    public function handle(Session $session, Terminal $terminal, ?int $areaId = null, ?int $replyTo = null): void
    {
        $area = $areaId !== null ? MessageArea::get($areaId) : AreaSelect::current($session);

        if ($area === null) {
            return;
        }

        if (! $session->can($area->acsWrite)) {
            $terminal->writeln("\r\n|12You can read but not post in " . PipeCodes::escape($area->name) . '.|07')->pause();

            return;
        }

        $original = $replyTo !== null ? Message::get($replyTo) : null;
        $composed = self::compose(
            $session,
            'Post in ' . $area->name,
            to: $original?->fromName ?? 'All',
            subject: $original !== null ? 'Re: ' . preg_replace('/^(re:\s*)+/i', '', $original->subject) : '',
            quote: $original !== null ? Pager::wrap($original->body, 75) : [],
        );

        if ($composed === null) {
            return;
        }

        $message = Message::create(
            areaId: $area->key(),
            replyToId: $original !== null ? (int) $original->id->value : null,
            userId: $session->user()->key(),
            fromName: $area->anonymous ? 'Anonymous' : $session->handle(),
            toName: $composed['to'],
            subject: $composed['subject'],
            body: $composed['body'],
            createdAt: new DateTimeImmutable(),
        );

        $user = $session->user();
        $user->posts++;
        $user->save();
        MessagePointer::mark($user->key(), $area->key(), (int) $message->id->value);

        Activity::mark($session, 'P');

        $recipient = User::findByHandle($composed['to']);

        if ($recipient !== null && ($other = $session->nodes->findUser($recipient->key())) !== null && $other !== $session) {
            $other->notify(new NodeMessage($session->handle() . ' wrote to you in ' . $area->name . ': ' . $composed['subject'], 'Messages'));
        }

        $terminal->writeln("\r\n|10Posted to " . PipeCodes::escape($area->name) . '.|07');
        \Amp\delay(0.7);
    }

    /**
     * Ask To/Subject and run the editor. Shared by posts, mail and feedback.
     *
     * @param list<string> $quote
     * @return array{to: string, subject: string, body: string}|null
     */
    public static function compose(Session $session, string $title, string $to = 'All', string $subject = '', array $quote = [], bool $askTo = true): ?array
    {
        $terminal = $session->terminal;
        $terminal->cls()->writeln('|00|23 ' . PipeCodes::escape(PipeCodes::pad($title, 'R', min(80, $terminal->info->cols) - 2)) . ' |07|16');

        if ($askTo) {
            $to = trim((string) $terminal->ask('|03To      |08» |15', 48, default: $to, escapable: true));

            if ($to === '') {
                return null;
            }

            $terminal->writeln();
        } else {
            $terminal->writeln('|03To      |08» |15' . PipeCodes::escape($to));
        }

        $subject = trim((string) $terminal->ask('|03Subject |08» |15', 72, default: $subject, escapable: true));
        $terminal->writeln();

        if ($subject === '') {
            return null;
        }

        $body = (new Editor($terminal, quote: $quote, top: 5))->run();
        $terminal->reset();

        if ($body === null || trim($body) === '') {
            $terminal->gotoXY(1, $terminal->info->rows)->clearEol()->writeln('|08Message discarded.|07');
            \Amp\delay(0.6);

            return null;
        }

        return ['to' => $to, 'subject' => $subject, 'body' => $body];
    }
}
