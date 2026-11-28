<?php

declare(strict_types=1);

namespace Carrier\Files\Storage;

use Amp\ByteStream\ReadableResourceStream;
use Amp\ByteStream\ReadableStream;

/**
 * Files in a folder on this machine. Every path stays inside $root: StorePath refuses "..", and
 * a symlink that points out of the root is refused when the file is opened.
 */
final readonly class LocalStore implements FileStore
{
    public function __construct(public string $root)
    {
    }

    public function exists(string $path): bool
    {
        return $this->existing($path) !== null;
    }

    public function size(string $path): ?int
    {
        $file = $this->existing($path);

        return $file !== null ? (int) filesize($file) : null;
    }

    public function put(string $path, string $localFile): void
    {
        $target = $this->root . '/' . StorePath::normalize($path);
        $directory = dirname($target);

        if (! is_dir($directory) && ! @mkdir($directory, 0o775, true) && ! is_dir($directory)) {
            throw new StoreException("Cannot create {$directory}");
        }

        if (! $this->inside((string) realpath($directory), allowRoot: true) || is_link($target)) {
            throw new InvalidStorePath($path);
        }

        $partial = $target . '.part-' . bin2hex(random_bytes(4));

        if (! @copy($localFile, $partial) || ! @rename($partial, $target)) {
            @unlink($partial);

            throw new StoreException("Cannot write {$path}");
        }
    }

    public function read(string $path): ReadableStream
    {
        $file = $this->existing($path) ?? throw new StoreException("No such file: {$path}");
        $handle = @fopen($file, 'rb');

        if ($handle === false) {
            throw new StoreException("Cannot open {$path}");
        }

        return new ReadableResourceStream($handle, 65_536);
    }

    public function delete(string $path): void
    {
        $file = $this->existing($path);

        if ($file !== null && ! @unlink($file)) {
            throw new StoreException("Cannot delete {$path}");
        }
    }

    public function temporaryUrl(string $path, string $downloadName, int $seconds): ?string
    {
        return null;
    }

    /** The real path of an existing file inside the root, or null. */
    private function existing(string $path): ?string
    {
        $real = realpath($this->root . '/' . StorePath::normalize($path));

        return $real !== false && is_file($real) && $this->inside($real) ? $real : null;
    }

    private function inside(string $real, bool $allowRoot = false): bool
    {
        $root = realpath($this->root);

        return $root !== false && $real !== '' && (str_starts_with($real, $root . DIRECTORY_SEPARATOR) || ($allowRoot && $real === $root));
    }
}
