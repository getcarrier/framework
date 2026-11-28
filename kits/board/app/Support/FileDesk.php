<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\FileArea;
use App\Models\FileDownload;
use App\Models\FileEntry;
use Carrier\Files\FileName;
use Carrier\Files\FilesConfig;
use Carrier\Files\FileTransfer;
use Carrier\Session\Session;
use Carrier\Terminal\PipeCodes;
use Carrier\Terminal\Terminal;
use DateTimeImmutable;

/** What the file modules share: the limits a caller is under, the details screen, downloads. */
final readonly class FileDesk
{
    public function __construct(
        private FilesConfig $config,
        private FileTransfer $transfer,
    ) {
    }

    /** Why the caller can't download $file now, or null when they can. Sysops have no limits. */
    public function refusal(Session $session, FileEntry $file): ?string
    {
        if ($session->isSysop()) {
            return null;
        }

        $userId = $session->user()->key();
        $today = FileDownload::today($userId);

        if ($this->config->dailyDownloadFiles > 0 && $today['files'] >= $this->config->dailyDownloadFiles) {
            return sprintf('You have downloaded %d files today, the daily limit.', $today['files']);
        }

        if ($this->config->dailyDownloadBytes > 0 && $today['bytes'] + $file->size > $this->config->dailyDownloadBytes) {
            return sprintf('That would take you past the daily limit of %s (%s used).', FileName::size($this->config->dailyDownloadBytes), FileName::size($today['bytes']));
        }

        if ($this->config->ratio > 0) {
            $allowed = $this->config->ratioFreeBytes + self::uploadedBytes($userId) * $this->config->ratio;

            if (FileDownload::totalBytes($userId) + $file->size > $allowed) {
                return sprintf('Your ratio is 1:%d. Upload something to earn %s more.', $this->config->ratio, FileName::size(FileDownload::totalBytes($userId) + $file->size - $allowed));
            }
        }

        return null;
    }

    /** Offer $file to the caller, after the access and limit checks. */
    public function download(Session $session, Terminal $terminal, FileArea $area, FileEntry $file): void
    {
        if (! $session->can($area->acsDownload)) {
            $terminal->writeln("\r\n|12You can't download from this area.|07")->pause();

            return;
        }

        if (($reason = $this->refusal($session, $file)) !== null) {
            $terminal->writeln("\r\n|12" . PipeCodes::escape($reason) . '|07')->pause();

            return;
        }

        $userId = $session->user()->key();
        $fileId = $file->key();
        $session->activity = 'Downloading ' . $file->name;

        // Runs when the browser fetches the file, possibly after this caller has hung up.
        $record = static function () use ($userId, $fileId): void {
            $entry = FileEntry::get($fileId);

            if ($entry === null) {
                return;
            }

            $entry->downloads++;
            $entry->lastDownloadAt = new DateTimeImmutable();
            $entry->save();
            FileDownload::create(userId: $userId, fileId: $fileId, bytes: $entry->size, createdAt: new DateTimeImmutable());
        };

        $this->transfer->send($session, $terminal, $this->config->store($area->store), $area->pathFor($file->name), $file->name, $file->size, $record);
    }

    /**
     * The details screen of one file. Returns the key pressed among $keys (always "D" and "Q"
     * are handled: D downloads and stays, Q or Escape returns null).
     */
    public function details(Session $session, Terminal $terminal, FileArea $area, FileEntry $file, string $keys = '', string $hint = ''): ?string
    {
        while (true) {
            $width = min(80, $terminal->info->cols);
            $terminal->cls();
            $terminal->writeln('|00|23 ' . Fmt::cell($area->name . ' » ' . $file->name, $width - 3) . ' |07|16');
            $terminal->writeln();
            $terminal->writeln(sprintf(' |03Size      |15%s |08(%s bytes)', FileName::size($file->size), number_format($file->size)));
            $terminal->writeln(sprintf(' |03Uploaded  |07%s |08by |11%s', $file->createdAt->format('Y-m-d H:i'), PipeCodes::escape($file->uploaderHandle ?: 'the sysop')));
            $terminal->writeln(sprintf(' |03Downloads |07%d%s', $file->downloads, $file->lastDownloadAt ? ' |08(last ' . Fmt::ago($file->lastDownloadAt) . ')' : ''));
            $terminal->writeln(' |03SHA-256   |08' . substr($file->sha256, 0, 32) . '…');

            if (! $file->approved) {
                $terminal->writeln(' |14Waiting for a sysop to approve it.');
            }

            $terminal->writeln()->writeln(Fmt::rule($width - 1));

            foreach (explode("\n", (string) ($file->description ?: '(no description)')) as $line) {
                $terminal->write(' |07')->text($line)->writeln();
            }

            $terminal->writeln(Fmt::rule($width - 1));
            $terminal->write("\r\n|08[|15D|08]ownload " . $hint . "[|15Q|08]uit |08» |07");
            $key = $terminal->hotkey('DQ' . $keys, escapable: true);

            if ($key === 'D') {
                $this->download($session, $terminal, $area, $file);
                $file = FileEntry::get($file->key()) ?? $file;
                continue;
            }

            return $key === 'Q' ? null : $key;
        }
    }

    /** "Today 2 of 20 files, 1.2M of 50.0M · ratio 1:3" for the bottom of file screens. */
    public function usage(Session $session): string
    {
        if ($session->isSysop()) {
            return 'Sysop: no download limits';
        }

        $today = FileDownload::today($session->user()->key());
        $parts = [];

        if ($this->config->dailyDownloadFiles > 0 || $this->config->dailyDownloadBytes > 0) {
            $parts[] = sprintf(
                'Today %d%s files, %s%s',
                $today['files'],
                $this->config->dailyDownloadFiles > 0 ? ' of ' . $this->config->dailyDownloadFiles : '',
                FileName::size($today['bytes']),
                $this->config->dailyDownloadBytes > 0 ? ' of ' . FileName::size($this->config->dailyDownloadBytes) : '',
            );
        }

        if ($this->config->ratio > 0) {
            $parts[] = sprintf('ratio 1:%d', $this->config->ratio);
        }

        return implode(' · ', $parts);
    }

    public static function uploadedBytes(int $userId): int
    {
        return array_sum(array_map(
            static fn (FileEntry $entry) => $entry->size,
            FileEntry::select()->where('uploaderId = ? AND approved = ?', $userId, true)->all(),
        ));
    }
}
