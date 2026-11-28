<?php

declare(strict_types=1);

namespace Carrier;

use Tempest\Console\ConsoleApplication;

/**
 * Entry point: `Carrier::console(__DIR__)->run()` in the application's console script.
 */
final class Carrier
{
    public const string VERSION = '0.2.0';

    public static function console(string $root): ConsoleApplication
    {
        return ConsoleApplication::boot(root: $root, name: 'carrier', loadBuiltInCommands: false);
    }

    /** The framework package's own directory (for its bundled resources). */
    public static function path(string $path = ''): string
    {
        return dirname(__DIR__) . ($path === '' ? '' : '/' . ltrim($path, '/'));
    }
}
