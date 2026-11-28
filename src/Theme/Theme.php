<?php

declare(strict_types=1);

namespace Carrier\Theme;

/**
 * A theme: a folder of art plus strings (prompts, colours) in theme.php.
 * Lookups fall back to the parent theme, normally "default".
 */
final readonly class Theme
{
    /**
     * @param array<string, mixed> $strings
     */
    public function __construct(
        public string $name,
        public string $path,
        public array $strings,
        public ?Theme $parent = null,
    ) {
    }

    public function get(string $key, mixed $default = null): mixed
    {
        if (array_key_exists($key, $this->strings)) {
            return $this->strings[$key];
        }

        return $this->parent?->get($key, $default) ?? $default;
    }

    public function title(): string
    {
        return (string) ($this->strings['name'] ?? ucfirst($this->name));
    }

    /** Art directories to search, most specific first. */
    public function artPaths(): array
    {
        return [$this->path . '/art', ...($this->parent?->artPaths() ?? [])];
    }
}
