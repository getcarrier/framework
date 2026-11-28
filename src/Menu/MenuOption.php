<?php

declare(strict_types=1);

namespace Carrier\Menu;

/**
 * One choice on a menu. Keys are a character ("M"), a slash command ("/G"),
 * or a key name: ENTER, ESCAPE, TAB, UP, DOWN, LEFT, RIGHT.
 */
final class MenuOption
{
    public ?Action $action = null;

    public ?string $acs = null;

    public bool $hidden = false;

    public ?string $activity = null;

    public function __construct(
        public string $key,
        public string $label = '',
    ) {
        $this->key = strtoupper($key);
    }

    public function goto(string $menu): self
    {
        $this->action = Action::goto($menu);

        return $this;
    }

    public function back(): self
    {
        $this->action = new Action(Action::BACK);

        return $this;
    }

    public function logoff(): self
    {
        $this->action = new Action(Action::LOGOFF);

        return $this;
    }

    /** @param class-string<Module> $module */
    public function module(string $module, array $args = []): self
    {
        $this->action = Action::module($module, $args);

        return $this;
    }

    public function door(string $door): self
    {
        $this->action = Action::door($door);

        return $this;
    }

    /** @param \Closure $callback receives Session/Terminal by type; may return a {@see Next} */
    public function call(\Closure $callback): self
    {
        $this->action = Action::call($callback);

        return $this;
    }

    public function art(string $name, bool|string $pause = true): self
    {
        $this->action = Action::art($name, $pause);

        return $this;
    }

    public function acs(string $acs): self
    {
        $this->acs = $acs;

        return $this;
    }

    public function hidden(bool $hidden = true): self
    {
        $this->hidden = $hidden;

        return $this;
    }

    /** What Who's Online shows while this option runs. */
    public function activity(string $activity): self
    {
        $this->activity = $activity;

        return $this;
    }

    /** Is this a printable hotkey (as opposed to ENTER, UP, /G ...)? */
    public function isHotkey(): bool
    {
        return mb_strlen($this->key) === 1;
    }

    public function displayKey(): string
    {
        return match ($this->key) {
            'ENTER' => '⏎',
            'ESCAPE' => 'Esc',
            default => $this->key,
        };
    }
}
