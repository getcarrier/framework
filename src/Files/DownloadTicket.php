<?php

declare(strict_types=1);

namespace Carrier\Files;

use Carrier\Files\Storage\FileStore;

/** A file offered to one caller: the link works until it expires and counts once. */
final class DownloadTicket
{
    public bool $served = false;

    /** @param (\Closure(): void)|null $onServed runs the first time the file is fetched */
    public function __construct(
        public readonly string $token,
        public readonly FileStore $store,
        public readonly string $path,
        public readonly string $name,
        public readonly int $size,
        public readonly float $expiresAt,
        public readonly ?\Closure $onServed = null,
    ) {
    }

    public function expired(): bool
    {
        return microtime(true) > $this->expiresAt;
    }
}
