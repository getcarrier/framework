<?php

declare(strict_types=1);

namespace Carrier\Files;

use Carrier\Files\Storage\FileStore;
use Carrier\Files\Storage\LocalStore;

use function Tempest\root_path;

/**
 * File areas: where files are stored, how callers move them, and the limits that apply.
 * A file area names one of $stores; "local" is storage/files unless the board defines it.
 */
final class FilesConfig
{
    /**
     * @param array<string, FileStore> $stores stores by name
     * @param string|null $publicUrl the web listener as callers' browsers reach it, e.g. "https://bbs.example.org";
     *                               null means "http://<BbsConfig hostname>:<web port>"
     * @param list<string> $extensions file extensions callers may upload, lowercase; [] allows any
     * @param int $dailyDownloadBytes bytes one caller may download per day; 0 = no limit
     * @param int $dailyDownloadFiles files one caller may download per day; 0 = no limit
     * @param int $ratio bytes a caller may download for every byte they uploaded; 0 = no ratio
     * @param int $ratioFreeBytes bytes a caller may download before the ratio applies
     * @param bool $validateUploads uploads stay hidden until a sysop approves them
     * @param list<string> $scanCommand a virus scanner run on every upload, "{file}" replaced by its path;
     *                                  a non-zero exit refuses the file. [] = no scan
     * @param int $linkMinutes how long a download or upload link works
     */
    public function __construct(
        public array $stores = [],
        public ?string $publicUrl = null,
        public int $maxUploadBytes = 10 * 1024 * 1024,
        public array $extensions = [
            'zip', '7z', 'rar', 'arj', 'lha', 'lzh', 'gz', 'tgz',
            'txt', 'nfo', 'diz', 'ans', 'asc', 'utf8ans', 'pipe', 'xb', 'pdf',
            'png', 'gif', 'jpg', 'jpeg',
            'mod', 'xm', 's3m', 'it', 'mid', 'sid',
        ],
        public int $dailyDownloadBytes = 50 * 1024 * 1024,
        public int $dailyDownloadFiles = 20,
        public int $ratio = 0,
        public int $ratioFreeBytes = 5 * 1024 * 1024,
        public bool $validateUploads = true,
        public array $scanCommand = [],
        public int $linkMinutes = 15,
    ) {
    }

    public function store(string $name): FileStore
    {
        if (isset($this->stores[$name])) {
            return $this->stores[$name];
        }

        if ($name === 'local') {
            return $this->stores['local'] = new LocalStore(root_path('storage/files'));
        }

        throw new \InvalidArgumentException("No file store named \"{$name}\" in FilesConfig");
    }
}
