<?php

declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;
use Tempest\Database\IsDatabaseModel;

/** One file in a file area. Uploads start unapproved when FilesConfig::$validateUploads is on. */
final class FileEntry
{
    use IsDatabaseModel;

    public int $areaId;

    public string $name;

    public int $size;

    public string $sha256;

    /** One line from the uploader, or the FILE_ID.DIZ inside the archive (up to ten lines). */
    public ?string $description = null;

    public ?int $uploaderId = null;

    public string $uploaderHandle = '';

    public bool $approved = true;

    public int $downloads = 0;

    public DateTimeImmutable $createdAt;

    public ?DateTimeImmutable $lastDownloadAt = null;

    public function key(): int
    {
        return (int) $this->id->value;
    }

    /** The first line of the description, for lists. */
    public function summary(): string
    {
        return strtok((string) $this->description, "\n") ?: '';
    }
}
