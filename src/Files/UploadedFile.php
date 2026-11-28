<?php

declare(strict_types=1);

namespace Carrier\Files;

/** A finished upload, waiting in a temporary file for the board to store or refuse it. */
final readonly class UploadedFile
{
    public function __construct(
        public string $name,
        public string $path,
        public int $size,
        public string $sha256,
        public string $mime,
    ) {
    }

    public function extension(): string
    {
        return FileName::extension($this->name);
    }

    /** Delete the temporary file. */
    public function discard(): void
    {
        is_file($this->path) && @unlink($this->path);
    }
}
