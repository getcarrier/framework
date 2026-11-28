<?php

declare(strict_types=1);

namespace Carrier\Files;

use Carrier\Terminal\Cp437;

/**
 * Reads FILE_ID.DIZ, the description uploaders put inside an archive: up to ten lines of 45
 * columns, CP437. Needs ext-zip; without it, or for other archive types, there is no DIZ.
 */
final class FileId
{
    public const int LINES = 10;

    public const int WIDTH = 45;

    public static function fromZip(string $path): ?string
    {
        if (! class_exists(\ZipArchive::class)) {
            return null;
        }

        $zip = new \ZipArchive();

        if ($zip->open($path, \ZipArchive::RDONLY) !== true) {
            return null;
        }

        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);

                if ($stat !== false && strcasecmp(basename($stat['name']), 'FILE_ID.DIZ') === 0 && $stat['size'] <= 4096) {
                    $text = $zip->getFromIndex($i);

                    return $text !== false ? self::clean($text) : null;
                }
            }
        } finally {
            $zip->close();
        }

        return null;
    }

    /** CP437 (or UTF-8) bytes to at most LINES lines of plain UTF-8 text. */
    public static function clean(string $text): ?string
    {
        $text = mb_check_encoding($text, 'UTF-8') ? $text : Cp437::decode($text);
        $text = (string) preg_replace('/\e\[[0-9;?]*[A-Za-z]/', '', $text); // ANSI colour in a DIZ
        $lines = preg_split('/\r\n|\r|\n/', (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text)) ?: [];
        $lines = array_map(static fn (string $line) => rtrim(mb_strimwidth($line, 0, self::WIDTH)), $lines);

        while ($lines !== [] && end($lines) === '') {
            array_pop($lines);
        }

        while ($lines !== [] && $lines[0] === '') {
            array_shift($lines);
        }

        return $lines === [] ? null : implode("\n", array_slice($lines, 0, self::LINES));
    }
}
