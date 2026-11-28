<?php

declare(strict_types=1);

namespace Carrier\Menu;

use Tempest\Container\Container;
use Tempest\Container\Singleton;

/**
 * All menus. Classes implementing {@see Menus} are discovered and define them on first use.
 */
#[Singleton]
final class MenuRegistry
{
    /** @var array<string, MenuDefinition> */
    private array $menus = [];

    /** @var list<MenuOption> options available on every menu */
    private array $globals = [];

    /** @var list<class-string<Menus>> */
    private array $definitions = [];

    private bool $loaded = false;

    public function __construct(private readonly Container $container)
    {
    }

    /** @param class-string<Menus> $class */
    public function addDefinitions(string $class): void
    {
        $this->definitions[] = $class;
        $this->loaded = false;
    }

    private function load(): void
    {
        if ($this->loaded) {
            return;
        }

        $this->loaded = true;

        foreach ($this->definitions as $class) {
            $this->container->get($class)->define($this);
        }

        $this->definitions = [];
    }

    /**
     * Define (or extend) a menu. With a callback the definition is passed to it;
     * the definition is returned either way for fluent use.
     */
    public function define(string $name, ?\Closure $callback = null): MenuDefinition
    {
        $menu = $this->menus[$name] ??= new MenuDefinition($name);

        if ($callback !== null) {
            $callback($menu);
        }

        return $menu;
    }

    /** Options available on every menu, hidden from listings: `$menus->global('/W', "Who's online")`. */
    public function global(string $key, string $label = ''): MenuOption
    {
        $option = (new MenuOption($key, $label))->hidden();
        $this->globals[] = $option;

        return $option;
    }

    public function get(string $name): MenuDefinition
    {
        $this->load();

        return $this->menus[$name] ?? throw new \InvalidArgumentException("Menu [{$name}] is not defined.");
    }

    public function has(string $name): bool
    {
        $this->load();

        return isset($this->menus[$name]);
    }

    /** @return array<string, MenuDefinition> */
    public function all(): array
    {
        $this->load();

        return $this->menus;
    }

    /** @return list<MenuOption> */
    public function globals(): array
    {
        $this->load();

        return $this->globals;
    }

    public function clear(): void
    {
        $this->menus = [];
        $this->globals = [];
    }
}
