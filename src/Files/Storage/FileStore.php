<?php

declare(strict_types=1);

namespace Carrier\Files\Storage;

use Amp\ByteStream\ReadableStream;

/**
 * Where a file area keeps its files: a folder on this machine, an S3 bucket, or anything else
 * that implements this. Paths are relative ("art/logo.zip") and checked by StorePath.
 *
 * Every method runs inside the board's single event loop, so an implementation must not block on
 * the network: use Amp clients, as S3Store does.
 */
interface FileStore
{
    public function exists(string $path): bool;

    /** Size in bytes, or null when the file does not exist. */
    public function size(string $path): ?int;

    /** Copy a file from this machine into the store, replacing any file at $path. */
    public function put(string $path, string $localFile): void;

    public function read(string $path): ReadableStream;

    public function delete(string $path): void;

    /**
     * A URL the caller's browser can fetch the file from directly for $seconds, or null when the
     * file has to be streamed through the board.
     */
    public function temporaryUrl(string $path, string $downloadName, int $seconds): ?string;
}
