<?php

declare(strict_types=1);

namespace App\Modules;

use App\Support\Fmt;
use Carrier\Menu\Module;
use Carrier\Session\Session;
use Carrier\Terminal\Terminal;

final class WhosOnline extends Module
{
    protected string $activity = "Checking who's online";

    public function handle(Session $session, Terminal $terminal): void
    {
        $this->header($terminal, $session, "Who's online", 'whosonline');
        $terminal->writeln('|08 Node  ' . Fmt::cell('Handle', 20) . Fmt::cell('Location', 18) . Fmt::cell('Doing', 26) . 'Via');
        $terminal->writeln(Fmt::rule(78));

        for ($node = 1; $node <= $session->nodes->maxNodes(); $node++) {
            $other = $session->nodes->node($node);

            if ($other === null) {
                if ($node <= 4) {
                    $terminal->writeln(sprintf(' |08%4d  waiting for a call', $node));
                }

                continue;
            }

            $terminal->writeln(sprintf(
                ' |15%4d  %s%s |03%s |07%s |08%s',
                $node,
                $other === $session ? '|14' : '|11',
                Fmt::cell($other->user?->handle ?? '(logging in)', 19),
                Fmt::cell($other->user?->location ?? '', 17),
                Fmt::cell($other->activity, 25),
                strtoupper($other->connection->protocol()),
            ));
        }

        $terminal->writeln(Fmt::rule(78));
        $terminal->pause();
    }
}
