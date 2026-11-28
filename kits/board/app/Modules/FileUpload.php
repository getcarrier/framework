<?php

declare(strict_types=1);

namespace App\Modules;

use App\Models\FileArea;
use App\Models\FileEntry;
use Carrier\Files\FileId;
use Carrier\Files\FileName;
use Carrier\Files\FilesConfig;
use Carrier\Files\FileTransfer;
use Carrier\Files\Storage\StoreException;
use Carrier\Files\UploadRules;
use Carrier\Log\Logger;
use Carrier\Menu\Module;
use Carrier\Session\Session;
use Carrier\Terminal\PipeCodes;
use Carrier\Terminal\Terminal;
use DateTimeImmutable;

/** Upload a file to the current area: receive it, check it, describe it, store it. */
final class FileUpload extends Module
{
    protected string $activity = 'Uploading a file';

    public function __construct(
        private readonly FilesConfig $config,
        private readonly FileTransfer $transfer,
        private readonly Logger $logger,
    ) {
    }

    public function handle(Session $session, Terminal $terminal, ?int $areaId = null): void
    {
        $area = $areaId !== null ? FileArea::get($areaId) : FileAreaSelect::current($session);

        if ($area === null || ! $session->can($area->acsList) || ! $session->can($area->acsUpload)) {
            $terminal->writeln("\r\n|12You can't upload to this area.|07")->pause();

            return;
        }

        $this->header($terminal, $session, 'Upload to ' . $area->name);
        $rules = UploadRules::from($this->config, $area->maxUploadBytes, $area->extensionList(), $area->name);
        $file = $this->transfer->receive($session, $terminal, $rules);

        if ($file === null) {
            return;
        }

        try {
            $existing = FileEntry::select()->where('areaId = ? AND (name = ? OR sha256 = ?)', $area->key(), $file->name, $file->sha256)->first();

            if ($existing !== null) {
                $terminal->writeln('|12' . ($existing->sha256 === $file->sha256
                    ? PipeCodes::escape($existing->name) . ' is already here.'
                    : 'A file named ' . PipeCodes::escape($file->name) . ' is already here. Rename yours and try again.') . '|07')->pause();

                return;
            }

            $description = $file->extension() === 'zip' ? FileId::fromZip($file->path) : null;

            if ($description !== null) {
                $terminal->writeln("\r\n|03FILE_ID.DIZ|08:|07");

                foreach (explode("\n", $description) as $line) {
                    $terminal->write('  ')->text($line)->writeln();
                }
            } else {
                $description = $terminal->ask("\r\n|03Describe it in one line|08: |15", 60, escapable: true);

                if ($description === null) {
                    $terminal->writeln("\r\n|07Upload cancelled.");

                    return;
                }

                $description = trim($description) !== '' ? trim($description) : null;
            }

            try {
                $this->config->store($area->store)->put($area->pathFor($file->name), $file->path);
            } catch (StoreException $e) {
                $this->logger->error('storing upload {name} failed: {error}', ['name' => $file->name, 'error' => $e->getMessage()]);
                $terminal->writeln("\r\n|12The board couldn't store the file. Try again later.|07")->pause();

                return;
            }

            $approved = ! $this->config->validateUploads || $session->isSysop();
            FileEntry::create(
                areaId: $area->key(),
                name: $file->name,
                size: $file->size,
                sha256: $file->sha256,
                description: $description,
                uploaderId: $session->user()->key(),
                uploaderHandle: $session->handle(),
                approved: $approved,
                createdAt: new DateTimeImmutable(),
            );
            $this->logger->info('{handle} uploaded {name} ({size}) to {area}', [
                'handle' => $session->handle(),
                'name' => $file->name,
                'size' => FileName::size($file->size),
                'area' => $area->key,
            ]);

            $terminal->writeln("\r\n|10Thanks! |15" . PipeCodes::escape($file->name) . '|10 is in ' . PipeCodes::escape($area->name)
                . ($approved ? '.' : ', waiting for a sysop to approve it.') . '|07')->pause();
        } finally {
            $file->discard();
        }
    }
}
