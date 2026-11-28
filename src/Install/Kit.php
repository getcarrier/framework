<?php

declare(strict_types=1);

namespace Carrier\Install;

use Carrier\Carrier;

/**
 * The kits bundled with the framework. A kit is a folder under kits/ laid out like a project
 * root; installing it copies its files into the project, where they belong to the board.
 */
enum Kit: string
{
    case Board = 'board';
    case Web = 'web';
    case Games = 'games';
    case Amber = 'amber';

    public function description(): string
    {
        return match ($this) {
            self::Board => 'Menus, login and apply, messages, mail, file areas, teleconference, oneliners, voting, bulletins, sysop tools, the default theme',
            self::Web => 'The browser terminal (xterm.js) and its status API',
            self::Games => 'Door games: Glowcrawl, Viper, Hi-Lo and an external door, The Oracle',
            self::Amber => 'The amber monochrome theme',
        };
    }

    /** @return list<self> kits that must be installed first */
    public function requires(): array
    {
        return match ($this) {
            self::Board => [],
            self::Web, self::Games, self::Amber => [self::Board],
        };
    }

    /** A file whose presence means the kit is installed. */
    public function marker(): string
    {
        return match ($this) {
            self::Board => 'app/Menus.php',
            self::Web => 'resources/web/index.html',
            self::Games => 'app/Doors/Glowcrawl.php',
            self::Amber => 'resources/themes/amber/theme.php',
        };
    }

    public function path(): string
    {
        return Carrier::path("kits/{$this->value}");
    }

    /** @return list<string> paths relative to the kit root */
    public function files(): array
    {
        $root = $this->path();
        $files = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->isFile()) {
                $files[] = substr($file->getPathname(), strlen($root) + 1);
            }
        }

        sort($files);

        return $files;
    }
}
