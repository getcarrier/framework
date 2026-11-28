<?php

declare(strict_types=1);

namespace Carrier\Menu;

/**
 * Where the menu runner goes after an option or module finishes.
 */
final readonly class Next
{
    public const string STAY = 'stay';
    public const string PROMPT = 'prompt';
    public const string MENU = 'menu';
    public const string RESET = 'reset';
    public const string BACK = 'back';
    public const string LOGOFF = 'logoff';

    private function __construct(
        public string $type,
        public ?string $menu = null,
    ) {
    }

    /** Redraw the current menu. */
    public static function stay(): self
    {
        return new self(self::STAY);
    }

    /** Stay without redrawing: only show the prompt again. */
    public static function prompt(): self
    {
        return new self(self::PROMPT);
    }

    /** Push a menu onto the history. */
    public static function menu(string $name): self
    {
        return new self(self::MENU, $name);
    }

    /** Replace the whole history with one menu (after login, for example). */
    public static function reset(string $name): self
    {
        return new self(self::RESET, $name);
    }

    public static function back(): self
    {
        return new self(self::BACK);
    }

    public static function logoff(): self
    {
        return new self(self::LOGOFF);
    }
}
