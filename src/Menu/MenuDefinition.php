<?php

declare(strict_types=1);

namespace Carrier\Menu;

/**
 * A menu, built fluently in a class implementing Carrier\Menu\Menus:
 *
 *   $menus->define('main', function (MenuDefinition $menu) {
 *       $menu->title('Main Menu')->art('main');
 *       $menu->option('M', 'Message areas')->goto('messages');
 *       $menu->option('G', 'Goodbye')->logoff();
 *   });
 */
final class MenuDefinition
{
    public string $title;

    public ?string $art = null;

    public ?string $prompt = null;

    public ?string $acs = null;

    /** Menu to go to when the caller fails the ACS (Mystic's "fallback"); null goes back. */
    public ?string $fallback = null;

    /** 'lightbar', 'hotkey', or null to follow the user's preference. */
    public ?string $style = null;

    public int $columns = 2;

    /** @var list<MenuOption> */
    public array $options = [];

    /** @var list<Action> steps run when the caller arrives at this menu */
    public array $onEnter = [];

    /** Go straight on to this menu after the on-enter steps (logon sequences). */
    public ?string $forward = null;

    /** Insert the configured doors as numbered options. */
    public bool $listDoors = false;

    /** Leave this menu out of the back history. */
    public bool $noHistory = false;

    public function __construct(public readonly string $name)
    {
        $this->title = ucwords(str_replace(['_', '-'], ' ', $name));
    }

    public function title(string $title): self
    {
        $this->title = $title;

        return $this;
    }

    public function art(string $name): self
    {
        $this->art = $name;

        return $this;
    }

    public function prompt(string $prompt): self
    {
        $this->prompt = $prompt;

        return $this;
    }

    public function acs(string $acs, ?string $fallback = null): self
    {
        $this->acs = $acs;
        $this->fallback = $fallback;

        return $this;
    }

    public function lightbar(): self
    {
        $this->style = 'lightbar';

        return $this;
    }

    public function hotkeys(): self
    {
        $this->style = 'hotkey';

        return $this;
    }

    public function columns(int $columns): self
    {
        $this->columns = max(1, $columns);

        return $this;
    }

    public function noHistory(): self
    {
        $this->noHistory = true;

        return $this;
    }

    public function option(string $key, string $label = ''): MenuOption
    {
        $option = new MenuOption($key, $label);
        $this->options[] = $option;

        return $option;
    }

    /** Run a module when the caller arrives (before the menu is drawn). */
    public function run(string $module, array $args = []): self
    {
        $this->onEnter[] = Action::module($module, $args);

        return $this;
    }

    /** Show art when the caller arrives. */
    public function show(string $art, bool|string $pause = true): self
    {
        $this->onEnter[] = Action::art($art, $pause);

        return $this;
    }

    public function then(\Closure $callback): self
    {
        $this->onEnter[] = Action::call($callback);

        return $this;
    }

    public function forward(string $menu): self
    {
        $this->forward = $menu;

        return $this;
    }

    public function doors(): self
    {
        $this->listDoors = true;

        return $this;
    }

    public function find(string $key): ?MenuOption
    {
        $key = strtoupper($key);

        foreach ($this->options as $option) {
            if ($option->key === $key) {
                return $option;
            }
        }

        return null;
    }
}
