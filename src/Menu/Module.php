<?php

declare(strict_types=1);

namespace Carrier\Menu;

use Carrier\Art\ArtPresenter;
use Carrier\Art\Screen;
use Carrier\Session\Session;
use Carrier\Terminal\Terminal;

use function Tempest\Container\get;

/**
 * A BBS feature (oneliners, message reader, user editor ...). The runner resolves the module
 * from the container (constructor injection works) and calls handle(), passing $session,
 * $terminal and any menu arguments by name; other parameters are injected:
 *
 *   final class Oneliners extends Module
 *   {
 *       public function handle(Session $session, Terminal $terminal): ?Next { ... }
 *   }
 *
 * Arguments given in the menu definition are passed by name.
 */
abstract class Module
{
    /** What Who's Online shows while the module runs. */
    protected string $activity = '';

    public function activity(): string
    {
        return $this->activity;
    }

    /** Draw named art; null when the theme has none (so the module can draw its own). */
    protected function art(Session $session, string $name, array $options = []): ?Screen
    {
        return get(ArtPresenter::class)->show($session, $name, $options);
    }

    /** A standard heading for screens with no art. */
    protected function header(Terminal $terminal, Session $session, string $title, ?string $art = null): ?Screen
    {
        if ($art !== null && ($screen = $this->art($session, $art)) !== null) {
            return $screen;
        }

        $terminal->cls();
        $template = (string) $session->theme()->get('header', "|08\u{2584}\u{2584} |15{title} |08{rule}\r\n");
        $rule = str_repeat("\u{2584}", max(0, min(80, $terminal->info->cols) - mb_strwidth($title) - 5));
        $terminal->write(strtr($template, ['{title}' => $title, '{rule}' => $rule]))->writeln();

        return null;
    }
}
