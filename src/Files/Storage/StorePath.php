<?php

declare(strict_types=1);

namespace Carrier\Files\Storage;

/** Normalises store paths and refuses any that could leave the store's root. */
final class StorePath
{
    /** @throws InvalidStorePath */
    public static function normalize(string $path): string
    {
        if ($path === '' || str_contains($path, "\0") || str_contains($path, '\\')) {
            throw new InvalidStorePath($path);
        }

        $parts = [];

        foreach (explode('/', $path) as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }

            if ($part === '..' || preg_match('/[\x00-\x1F\x7F]/', $part) === 1) {
                throw new InvalidStorePath($path);
            }

            $parts[] = $part;
        }

        if ($parts === []) {
            throw new InvalidStorePath($path);
        }

        return implode('/', $parts);
    }

    public static function join(string ...$parts): string
    {
        return self::normalize(implode('/', array_filter($parts, static fn (string $part) => $part !== '')));
    }
}
