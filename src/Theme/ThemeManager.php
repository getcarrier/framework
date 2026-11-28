<?php

declare(strict_types=1);

namespace Carrier\Theme;

use Carrier\Config\BbsConfig;
use Carrier\Session\Session;
use Tempest\Container\Singleton;

/** Themes live in resources/themes/<name>: a theme.php with strings, and an art/ folder. */
#[Singleton]
final class ThemeManager
{
    /** @var array<string, Theme> */
    private array $themes = [];

    private readonly string $path;

    private readonly string $default;

    public function __construct(BbsConfig $config)
    {
        $this->path = $config->resources('themes');
        $this->default = $config->theme;
    }

    public function for(Session $session): Theme
    {
        $name = (string) ($session->user?->setting('theme') ?? $session->data['theme'] ?? $this->default);

        return $this->get($name);
    }

    public function get(string $name): Theme
    {
        if (isset($this->themes[$name])) {
            return $this->themes[$name];
        }

        $dir = $this->path . '/' . basename($name);

        if (! is_dir($dir)) {
            return $name === $this->default ? $this->themes[$name] = new Theme($name, $dir, []) : $this->get($this->default);
        }

        $strings = is_file($dir . '/theme.php') ? (array) require $dir . '/theme.php' : [];
        $parentName = $strings['extends'] ?? ($name === 'default' ? null : 'default');
        $parent = $parentName !== null && $parentName !== $name ? $this->get((string) $parentName) : null;

        return $this->themes[$name] = new Theme($name, $dir, $strings, $parent);
    }

    /** @return list<Theme> every theme with a folder, for the theme picker */
    public function all(): array
    {
        $themes = [];

        foreach (glob($this->path . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
            $theme = $this->get(basename($dir));

            if ($theme->get('hidden', false) !== true) {
                $themes[] = $theme;
            }
        }

        return $themes;
    }

    public function flush(): void
    {
        $this->themes = [];
    }
}
