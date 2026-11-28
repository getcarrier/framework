<?php

declare(strict_types=1);

namespace App\Support;

use Carrier\Art\ArtPresenter;
use Carrier\Session\Session;

/**
 * Connection pipeline step: the modem handshake line and the board's connect screen.
 */
final readonly class ShowConnectArt
{
    public function __construct(private ArtPresenter $art)
    {
    }

    public function handle(Session $session, \Closure $next): mixed
    {
        $terminal = $session->terminal;
        $terminal->cls()->writeln(sprintf(
            '|08CONNECT 115200/%s/%s · Carrier %s · node %d of %d|07',
            strtoupper($session->connection->protocol()),
            $terminal->info->encoding->label(),
            \Carrier\Carrier::VERSION,
            $session->node,
            $session->config->nodes,
        ));

        if ($this->art->exists($session, 'connect')) {
            \Amp\delay(0.4);
            // Callers the transport already logged in (SSH, rlogin) skip the pause.
            $known = $session->connection->credentials() !== null;
            $this->art->show($session, 'connect', ['pause' => ! $known]);

            if ($known) {
                \Amp\delay(0.8);
            }
        }

        return $next($session);
    }
}
