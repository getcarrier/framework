<?php

declare(strict_types=1);

namespace Carrier\Menu;

/**
 * What a menu option (or a menu's on-enter step) does.
 */
final readonly class Action
{
    public const string GOTO = 'goto';
    public const string BACK = 'back';
    public const string LOGOFF = 'logoff';
    public const string MODULE = 'module';
    public const string DOOR = 'door';
    public const string CALL = 'call';
    public const string ART = 'art';

    /** @param array<string, mixed> $args */
    public function __construct(
        public string $type,
        public mixed $target = null,
        public array $args = [],
    ) {
    }

    public static function goto(string $menu): self
    {
        return new self(self::GOTO, $menu);
    }

    /** @param class-string<Module> $module */
    public static function module(string $module, array $args = []): self
    {
        return new self(self::MODULE, $module, $args);
    }

    public static function door(string $door): self
    {
        return new self(self::DOOR, $door);
    }

    public static function call(\Closure $callback): self
    {
        return new self(self::CALL, $callback);
    }

    public static function art(string $name, bool|string $pause = true): self
    {
        return new self(self::ART, $name, ['pause' => $pause]);
    }
}
