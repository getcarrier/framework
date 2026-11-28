<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Caller;
use Carrier\Session\Session;

/** Marks the current call in Last Callers: P posted, M mailed, D door, O oneliner, V voted, C chat. */
final class Activity
{
    public static function mark(Session $session, string $flag): void
    {
        if (! isset($session->data['caller_id'])) {
            return;
        }

        $call = Caller::get($session->data['caller_id']);

        if ($call !== null && ! str_contains($call->actions, $flag)) {
            $call->actions .= $flag;
            $call->save();
        }
    }
}
