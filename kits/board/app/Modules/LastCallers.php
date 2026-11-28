<?php

declare(strict_types=1);

namespace App\Modules;

use App\Config\BoardConfig;
use App\Models\Caller;
use App\Support\Fmt;
use Carrier\Auth\User;
use Carrier\Menu\Module;
use Carrier\Session\Session;
use Carrier\Terminal\Terminal;
use Tempest\Database\Direction;

final class LastCallers extends Module
{
    protected string $activity = 'Viewing last callers';

    public function __construct(private readonly BoardConfig $board)
    {
    }

    public function handle(Session $session, Terminal $terminal): void
    {
        $this->header($terminal, $session, 'Last callers', 'lastcallers');
        $terminal->writeln('|08 Node  Handle              Location              When         Via    Did');
        $terminal->writeln(Fmt::rule(78));

        $callers = Caller::select()->orderBy('loggedInAt', Direction::DESC)->limit($this->board->lastCallers)->all();

        foreach ($callers as $call) {
            $user = User::get($call->userId);
            $terminal->writeln(sprintf(
                ' |15%4d  |11%s |03%s |07%s |08%s |14%s',
                $call->node,
                Fmt::cell($user?->handle ?? '(deleted)', 19),
                Fmt::cell($user?->location ?? '', 21),
                Fmt::cell($call->loggedInAt->format('M d H:i'), 12),
                Fmt::cell(strtoupper($call->protocol), 6),
                Fmt::cell($call->actions, 5),
            ));
        }

        $terminal->writeln(Fmt::rule(78));
        $terminal->writeln('|08 Did: |07P|08osted |07M|08ailed |07D|08oor |07O|08neliner |07V|08oted |07C|08hat');
        $terminal->pause();
    }
}
