<?php

declare(strict_types=1);

namespace Carrier\Menu;

use Amp\CancelledException;
use Carrier\Art\ArtPresenter;
use Carrier\Art\Mci;
use Carrier\Art\Screen;
use Carrier\Door\DoorDefinition;
use Carrier\Door\DoorManager;
use Carrier\Session\NodeMessage;
use Carrier\Session\Session;
use Carrier\Terminal\Key;
use Carrier\Terminal\KeyCode;
use Carrier\Terminal\Mouse;
use Carrier\Terminal\PipeCodes;
use Carrier\Terminal\Terminal;
use Carrier\Terminal\Widgets\Lightbar;
use Carrier\Terminal\Widgets\LightbarItem;
use Carrier\Log\Logger;
use Tempest\Container\Container;

/**
 * Drives a caller through the menus: history stack, ACS, art or generated screens,
 * hotkey or lightbar input, node-message interrupts and the daily time limit.
 */
final class MenuRunner
{
    private const array KEY_NAMES = [
        'ENTER' => KeyCode::Enter, 'ESCAPE' => KeyCode::Escape, 'TAB' => KeyCode::Tab,
        'UP' => KeyCode::Up, 'DOWN' => KeyCode::Down, 'LEFT' => KeyCode::Left, 'RIGHT' => KeyCode::Right,
    ];

    /** @var list<string> */
    private array $stack = [];

    private bool $warnedTime = false;

    public function __construct(
        private readonly Container $container,
        private readonly MenuRegistry $menus,
        private readonly ArtPresenter $art,
        private readonly ModuleRunner $modules,
        private readonly DoorManager $doors,
        private readonly Mci $mci,
        private readonly Logger $logger,
    ) {
    }

    public function run(Session $session, string $start): void
    {
        $this->stack = [];
        $next = Next::menu($start);
        $redraw = true;
        $layout = null;

        while (true) {
            if ($next !== null) {
                $follow = $this->navigate($session, $next);

                if ($follow === false) {
                    $this->logoff($session);

                    return;
                }

                $redraw = $next->type !== Next::PROMPT || $layout === null;
                $next = $follow instanceof Next ? $follow : null;

                if ($next !== null) {
                    continue;
                }
            }

            if ($this->stack === []) {
                $this->logoff($session);

                return;
            }

            if ($this->timeIsUp($session)) {
                return;
            }

            $menu = $this->menus->get(end($this->stack));
            $session->activity = PipeCodes::strip($this->title($session, $menu));

            if ($redraw || $layout === null) {
                $layout = $this->display($session, $menu);
            } elseif ($layout->style === 'hotkey') {
                $this->prompt($session, $menu);
            }

            try {
                $option = $this->select($session, $menu, $layout);
            } catch (CancelledException) {
                $this->showMessages($session);
                $next = Next::stay();
                continue;
            }

            if ($option === '?') {
                $next = Next::stay();
                continue;
            }

            if ($option === null) {
                $next = Next::prompt();
                continue;
            }

            $next = $this->execute($session, $option->action ?? new Action(Action::BACK), $option) ?? Next::stay();
        }
    }

    // ----------------------------------------------------------- navigation

    /**
     * Apply a transition. Returns false to log off, a follow-up Next (forwarding,
     * on-enter steps that navigate), or true to settle on the current menu.
     */
    private function navigate(Session $session, Next $next): Next|bool
    {
        switch ($next->type) {
            case Next::LOGOFF:
                return false;
            case Next::BACK:
                array_pop($this->stack);

                return $this->stack === [] ? false : true;
            case Next::STAY:
            case Next::PROMPT:
                return true;
            case Next::RESET:
                $this->stack = [];
                // fall through
            case Next::MENU:
                return $this->enter($session, (string) $next->menu);
        }

        return true;
    }

    private function enter(Session $session, string $name): Next|bool
    {
        if (! $this->menus->has($name)) {
            $this->logger->error('Menu {menu} is not defined', ['menu' => $name]);
            $session->terminal->writeln("\r\n|12Menu '{$name}' is not available.|07")->pause();

            return $this->stack === [] ? false : true;
        }

        $menu = $this->menus->get($name);

        if (! $session->can($menu->acs)) {
            if ($menu->fallback !== null && $menu->fallback !== $name) {
                return Next::menu($menu->fallback);
            }

            $session->terminal->writeln("\r\n|12Access denied.|07");
            $session->terminal->pause();

            return $this->stack === [] ? false : true;
        }

        $current = end($this->stack);

        if ($current !== false && $this->menus->has($current) && $this->menus->get($current)->noHistory) {
            array_pop($this->stack);
        }

        if (end($this->stack) !== $name) {
            $this->stack[] = $name;
        }

        foreach ($menu->onEnter as $step) {
            $result = $this->execute($session, $step, null);

            if ($result !== null && ! in_array($result->type, [Next::STAY, Next::PROMPT], true)) {
                return $result;
            }
        }

        if ($menu->forward !== null) {
            array_pop($this->stack);

            return Next::menu($menu->forward);
        }

        return true;
    }

    private function execute(Session $session, Action $action, ?MenuOption $option): ?Next
    {
        $terminal = $session->terminal;

        return match ($action->type) {
            Action::GOTO => Next::menu((string) $action->target),
            Action::BACK => Next::back(),
            Action::LOGOFF => $terminal->confirm("\r\n|07Log off now?", true) ? Next::logoff() : Next::stay(),
            Action::MODULE => $this->modules->run((string) $action->target, $session, $action->args, $option?->activity),
            Action::DOOR => $this->doors->launch((string) $action->target, $session) ?? Next::stay(),
            Action::ART => $this->showArt($session, (string) $action->target, $action->args['pause'] ?? true),
            Action::CALL => ($r = $this->container->invoke($action->target, session: $session, terminal: $terminal)) instanceof Next ? $r : null,
            default => null,
        };
    }

    private function showArt(Session $session, string $name, bool|string $pause): ?Next
    {
        if ($this->art->show($session, $name, ['pause' => $pause]) === null) {
            $session->terminal->writeln("\r\n|08(no art named {$name})|07");
        }

        return null;
    }

    // -------------------------------------------------------------- display

    /** @return list<MenuOption> options the caller may use on this menu */
    private function options(Session $session, MenuDefinition $menu): array
    {
        $options = $menu->options;

        if ($menu->listDoors) {
            $doorOptions = [];
            $keys = [...range('1', '9'), ...range('A', 'Z')];
            $i = 0;

            foreach ($this->doors->available($session) as $name => $door) {
                /** @var DoorDefinition $door */
                while ($menu->find($keys[$i] ?? '') !== null) {
                    $i++;
                }

                if (! isset($keys[$i])) {
                    break;
                }

                $doorOptions[] = (new MenuOption($keys[$i++], $door->title))->door($name);
            }

            $options = [...$doorOptions, ...$options];
        }

        $options = [...$options, ...$this->menus->globals()];

        return array_values(array_filter($options, static fn (MenuOption $o) => $session->can($o->acs)));
    }

    private function display(Session $session, MenuDefinition $menu): MenuLayout
    {
        $terminal = $session->terminal;
        $options = $this->options($session, $menu);
        $visible = array_values(array_filter($options, static fn (MenuOption $o) => ! $o->hidden));
        $style = $menu->style ?? (string) ($session->user?->setting('menu_style') ?? $session->config->menuStyle);
        $theme = $session->theme();
        $screen = $menu->art !== null ? $this->art->show($session, $menu->art) : null;
        $items = [];

        if ($screen !== null) {
            $items = $this->itemsFromViews($session, $screen, $visible);

            if ($items === []) {
                $style = 'hotkey'; // the art draws its own options; we only know the keys
            }
        } else {
            $items = $this->generate($session, $menu, $visible);
        }

        if (! $terminal->info->ansi) {
            $style = 'hotkey';
        }

        $layout = new MenuLayout($style, $screen, $items, $visible, $options);

        if ($style === 'lightbar' && $items !== []) {
            $statusRow = $screen === null ? min($terminal->info->rows, max(array_map(static fn (LightbarItem $i) => $i->row, $items)) + 2) : null;

            if ($statusRow !== null) {
                $terminal->gotoXY(1, $statusRow)->write((string) $theme->get(
                    'menu.lightbar_hint',
                    '|08  ' . "\u{2190}\u{2191}\u{2193}\u{2192}" . ' move  |07Enter|08 select  |07Esc|08 back  |07hotkeys|08 work too    |08[|07|TL|08 min left]',
                ));
            }
        } else {
            $layout = new MenuLayout('hotkey', $screen, $items, $visible, $options);
            $this->prompt($session, $menu);
        }

        return $layout;
    }

    /**
     * @param list<MenuOption> $options
     * @return list<LightbarItem>
     */
    private function generate(Session $session, MenuDefinition $menu, array $options): array
    {
        $terminal = $session->terminal;
        $theme = $session->theme();
        $width = min(80, $terminal->info->cols);
        $columns = $width < 60 ? 1 : $menu->columns;
        $columnWidth = intdiv($width - 2, $columns);

        $terminal->cls();
        $header = (string) $theme->get('menu.header', "|08\u{250C}{rule}\u{2510}\r\n|08\u{2502}|15 {bbs} |08\u{00B7} |11{title}{pad}|08\u{2502}\r\n|08\u{2514}{rule}\u{2518}\r\n");
        $bbs = PipeCodes::escape($session->config->name);
        $title = $this->title($session, $menu);
        $pad = str_repeat(' ', max(0, $width - 7 - mb_strwidth($session->config->name) - PipeCodes::length($title)));
        $terminal->write(strtr($header, ['{rule}' => str_repeat("\u{2500}", $width - 2), '{bbs}' => $bbs, '{title}' => $title, '{pad}' => $pad]));
        $terminal->writeln();

        $template = (string) $theme->get('menu.item', ' |08[|15{key}|08] |07{label}');
        $rows = (int) ceil(count($options) / $columns);
        $top = 5;
        $items = [];

        foreach ($options as $i => $option) {
            $column = intdiv($i, max(1, $rows));
            $row = $top + ($i % max(1, $rows));
            $col = 2 + $column * $columnWidth;
            $label = $this->mci()->substitute($option->label, $session);
            $terminal->gotoXY($col, $row)->write(strtr($template, ['{key}' => PipeCodes::escape($option->displayKey()), '{label}' => $label]));
            $items[] = new LightbarItem($col, $row, $columnWidth - 2, ' ' . $option->displayKey() . "\u{2502} " . PipeCodes::strip($label), $option->isHotkey() ? $option->key : null);
        }

        $terminal->gotoXY(1, $top + $rows)->writeln();

        return $items;
    }

    /**
     * Lightbar items placed by %VM1 (vertical) or %HM1 (horizontal) views in the menu art.
     *
     * @param list<MenuOption> $options
     * @return list<LightbarItem>
     */
    private function itemsFromViews(Session $session, Screen $screen, array $options): array
    {
        $view = $screen->view('VM1') ?? $screen->view('HM1');

        if ($view === null) {
            return [];
        }

        $items = [];
        $width = max($view->width, ...array_map(static fn (MenuOption $o) => mb_strwidth($o->label) + 2, $options ?: [new MenuOption('X', '')]));
        $col = $view->col;

        foreach ($options as $i => $option) {
            $label = ' ' . PipeCodes::strip($this->mci()->substitute($option->label, $session)) . ' ';

            if ($view->type === 'VM') {
                $items[] = new LightbarItem($view->col, $view->row + $i, $width, $label, $option->isHotkey() ? $option->key : null, $view->color(), $view->focusAttr !== null ? $view->color(true) : null);
            } else {
                $items[] = new LightbarItem($col, $view->row, mb_strwidth($label), $label, $option->isHotkey() ? $option->key : null, $view->color(), $view->focusAttr !== null ? $view->color(true) : null);
                $col += mb_strwidth($label) + 1;
            }
        }

        return $items;
    }

    private function prompt(Session $session, MenuDefinition $menu): void
    {
        $template = $menu->prompt ?? (string) $session->theme()->get('menu.prompt', "\r\n|08[|07|TL|08 min] |03{title} |08\u{00BB} |15");
        $session->terminal->write(strtr($template, ['{title}' => $this->title($session, $menu)]));
    }

    /** The menu title with MCI codes filled in (titles may use pipe colours). */
    private function title(Session $session, MenuDefinition $menu): string
    {
        return $this->mci()->substitute($menu->title, $session);
    }

    private function mci(): Mci
    {
        return $this->mci;
    }

    // ---------------------------------------------------------------- input

    /** @return MenuOption|string|null the option, '?' to redisplay, or null for no match */
    private function select(Session $session, MenuDefinition $menu, MenuLayout $layout): MenuOption|string|null
    {
        $terminal = $session->terminal;
        $interrupt = $session->interruption();

        if ($layout->style === 'lightbar') {
            $selectable = $layout->visible;
            $passKeys = [...array_values(self::KEY_NAMES), '?', '/'];
            $passKeys = array_values(array_filter($passKeys, static fn ($k) => $k !== KeyCode::Enter && $k !== KeyCode::Up && $k !== KeyCode::Down && $k !== KeyCode::Left && $k !== KeyCode::Right && $k !== KeyCode::Tab));
            $index = (new Lightbar($terminal, $layout->items, (string) $session->theme()->get('menu.normal', '|07|16'), (string) $session->theme()->get('menu.focus', '|15|17'), $session->data['lightbar.' . $menu->name] ?? 0))
                ->run($interrupt, $passKeys);

            if (is_int($index)) {
                $session->data['lightbar.' . $menu->name] = $index;
                $terminal->reset();

                return $selectable[$index] ?? null;
            }

            $key = $index ?? new Key(KeyCode::Escape);
        } else {
            // A tap on a line of a generated menu picks that option; taps elsewhere are ignored.
            while (($key = $terminal->readInput(cancellation: $interrupt)) instanceof Mouse) {
                $hit = $key->isClick() ? $this->itemAt($layout->items, $key->col, $key->row) : null;

                if ($hit === null || ! isset($layout->visible[$hit])) {
                    continue;
                }

                $option = $layout->visible[$hit];

                if ($option->isHotkey()) {
                    $terminal->writeln('|15' . PipeCodes::escape($option->key) . '|07');
                }

                return $option;
            }
        }

        if ($key === null) {
            return null;
        }

        if ($key->isChar('?') && $this->match($layout->options, $key) === null) {
            return '?';
        }

        if ($key->isChar('/')) {
            $terminal->text('/');
            $rest = $terminal->readLine(max: 8, upper: true, escapable: true);
            $terminal->writeln();

            return $rest === null ? null : $this->find($layout->options, '/' . $rest);
        }

        $option = $this->match($layout->options, $key);

        if ($option === null && $key->is(KeyCode::Escape) && count($this->stack) > 1) {
            return (new MenuOption('ESCAPE'))->back();
        }

        if ($option !== null && $layout->style === 'hotkey' && $option->isHotkey()) {
            $terminal->writeln('|15' . PipeCodes::escape($option->key) . '|07');
        }

        return $option;
    }

    /** @param list<LightbarItem> $items */
    private function itemAt(array $items, int $col, int $row): ?int
    {
        foreach ($items as $i => $item) {
            if ($item->row === $row && $col >= $item->col && $col < $item->col + max(1, $item->width)) {
                return $i;
            }
        }

        return null;
    }

    /** @param list<MenuOption> $options */
    private function match(array $options, Key $key): ?MenuOption
    {
        foreach ($options as $option) {
            $code = self::KEY_NAMES[$option->key] ?? null;

            if (($code !== null && $key->is($code)) || ($code === null && $option->isHotkey() && $key->isChar($option->key))) {
                return $option;
            }
        }

        return null;
    }

    /** @param list<MenuOption> $options */
    private function find(array $options, string $key): ?MenuOption
    {
        foreach ($options as $option) {
            if ($option->key === strtoupper($key)) {
                return $option;
            }
        }

        return null;
    }

    // -------------------------------------------------------- housekeeping

    private function showMessages(Session $session): void
    {
        $terminal = $session->terminal;
        $messages = $session->takeMessages();

        if ($messages === []) {
            return;
        }

        $terminal->reset()->writeln("\r\n");

        foreach ($messages as $message) {
            $from = $message->fromNode !== null ? "{$message->from} |08(node {$message->fromNode})" : $message->from;
            $label = match ($message->kind) {
                NodeMessage::PAGE => '|14Message from |15' . PipeCodes::escape($from),
                NodeMessage::BROADCAST => '|12Broadcast from |15' . PipeCodes::escape($from),
                default => '|11' . PipeCodes::escape($from),
            };

            $terminal->bell()->writeln("|08\u{2590}|00|23 \u{25BA} |16 {$label}|08:|07 ")->text('   ' . $message->text)->writeln();
        }

        $terminal->writeln();
        $terminal->pause();
    }

    private function timeIsUp(Session $session): bool
    {
        $left = $session->minutesLeft();

        if ($left === null) {
            return false;
        }

        if ($left <= 0) {
            $session->terminal->writeln("\r\n\r\n|12Your time is up for today. |07Call again tomorrow!");
            $this->logoff($session, confirm: false);

            return true;
        }

        if ($left <= 5 && ! $this->warnedTime) {
            $this->warnedTime = true;
            $session->notify(new NodeMessage("You have {$left} minute(s) left today.", 'System'));
        }

        return false;
    }

    private function logoff(Session $session, bool $confirm = false): void
    {
        $terminal = $session->terminal;

        if ($session->connection->isClosed()) {
            return;
        }

        if ($this->art->show($session, 'logoff') === null) {
            $terminal->writeln("\r\n\r\n|07Thanks for calling |15|BN|07, |11" . PipeCodes::escape($session->handle()) . "|07!\r\n|08NO CARRIER|07");
        }

        $terminal->reset()->writeln();
    }
}
