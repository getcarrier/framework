<?php

declare(strict_types=1);

namespace Carrier\Session\Middleware;

use Carrier\Log\Logger;
use Carrier\Session\Session;

/** Probe the caller's terminal before anything is drawn. */
final readonly class DetectTerminal
{
    public function __construct(private Logger $logger)
    {
    }

    public function handle(Session $session, \Closure $next): mixed
    {
        $terminal = $session->terminal;
        $terminal->probe();

        $this->logger->debug('Node {node}: terminal {info}', ['node' => $session->node, 'info' => $terminal->info->describe()]);

        if (! $terminal->info->ansi && $session->config->requireAnsi) {
            $terminal->writeln("\r\nThis system needs an ANSI terminal. Try SyncTERM, NetRunner or PuTTY.");

            return null;
        }

        // Clicks and taps work in menus, lists and prompts on terminals that report them.
        $terminal->enableMouse();

        return $next($session);
    }
}
