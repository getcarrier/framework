<?php

declare(strict_types=1);

namespace App\Models;

use Tempest\Database\IsDatabaseModel;

/**
 * A file area: a folder of files in one store (FilesConfig::$stores), with its own access rules
 * and, optionally, its own upload limits.
 */
final class FileArea
{
    use IsDatabaseModel;

    public string $key;

    public string $name;

    public ?string $description = null;

    /** Name of the store in FilesConfig; "local" is storage/files. */
    public string $store = 'local';

    /** Folder inside the store; files are at "<folder>/<file name>". */
    public string $folder = '';

    public ?string $acsList = null;

    public ?string $acsDownload = null;

    public ?string $acsUpload = null;

    /** Overrides FilesConfig::$maxUploadBytes for this area. */
    public ?int $maxUploadBytes = null;

    /** Comma-separated extensions; overrides FilesConfig::$extensions for this area. */
    public ?string $extensions = null;

    public int $sort = 0;

    public function key(): int
    {
        return (int) $this->id->value;
    }

    /** Files callers can see: approved ones. */
    public function fileCount(): int
    {
        return FileEntry::count()->where('areaId = ? AND approved = ?', $this->key(), true)->execute();
    }

    /** @return list<string>|null */
    public function extensionList(): ?array
    {
        return $this->extensions === null ? null : array_values(array_filter(array_map(
            static fn (string $x) => strtolower(trim($x, " .")),
            explode(',', $this->extensions),
        )));
    }

    public function pathFor(string $name): string
    {
        return $this->folder !== '' ? $this->folder . '/' . $name : $name;
    }
}
