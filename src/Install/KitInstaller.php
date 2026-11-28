<?php

declare(strict_types=1);

namespace Carrier\Install;

use function Tempest\root_path;

/** Copies a kit's files into the project root. Existing files are kept unless forced. */
final class KitInstaller
{
    public function isInstalled(Kit $kit, ?string $root = null): bool
    {
        return is_file(($root ?? root_path()) . '/' . $kit->marker());
    }

    /** @return array{created: list<string>, replaced: list<string>, kept: list<string>} */
    public function install(Kit $kit, bool $force = false, ?string $root = null): array
    {
        $root ??= root_path();
        $result = ['created' => [], 'replaced' => [], 'kept' => []];

        foreach ($kit->files() as $file) {
            $source = $kit->path() . '/' . $file;
            $target = $root . '/' . $file;
            $exists = is_file($target);

            if ($exists && ! $force) {
                $result['kept'][] = $file;

                continue;
            }

            is_dir(dirname($target)) || mkdir(dirname($target), 0o775, true);
            copy($source, $target);
            is_executable($source) && chmod($target, fileperms($source) & 0o777);
            $result[$exists ? 'replaced' : 'created'][] = $file;
        }

        return $result;
    }
}
