<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Models\Caller;
use Carrier\Events\UserLoggedIn;
use Carrier\Events\UserLoggedOut;
use Carrier\Session\NodeMessage;
use DateTimeImmutable;
use Tempest\Database\Direction;
use Tempest\EventBus\EventHandler;

/** Records calls for Last Callers and tells the other nodes who came and went. */
final class CallLog
{
    #[EventHandler]
    public function loggedIn(UserLoggedIn $event): void
    {
        $session = $event->session;
        $userId = $session->user()->key();
        $previous = Caller::select()->where('userId = ?', $userId)->orderBy('loggedInAt', Direction::DESC)->first();
        $session->data['previous_login'] = $previous?->loggedInAt->getTimestamp() ?? 0;

        $call = Caller::create(
            userId: $userId,
            node: $session->node,
            protocol: $session->connection->protocol(),
            address: preg_replace('/:\d+$/', '', $session->connection->remoteAddress()),
            terminal: mb_substr($session->terminal->info->describe(), 0, 64),
            actions: '',
            loggedInAt: new DateTimeImmutable(),
        );

        $session->data['caller_id'] = $call->id->value;

        $session->nodes->broadcast(new NodeMessage(sprintf(
            '%s just logged in on node %d%s.',
            $session->handle(),
            $session->node,
            $session->user()->location ? ' from ' . $session->user()->location : '',
        )), $session);
    }

    #[EventHandler]
    public function loggedOut(UserLoggedOut $event): void
    {
        $session = $event->session;

        if (isset($session->data['caller_id']) && ($call = Caller::get($session->data['caller_id'])) !== null) {
            $call->loggedOutAt = new DateTimeImmutable();
            $call->save();
        }

        $session->nodes->broadcast(new NodeMessage($session->handle() . ' has left the building.'), $session);
    }
}
