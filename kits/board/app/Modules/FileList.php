<?php

declare(strict_types=1);

namespace App\Modules;

use App\Models\FileArea;
use App\Models\FileEntry;
use App\Support\FileDesk;
use App\Support\Fmt;
use Carrier\Files\FileName;
use Carrier\Menu\Module;
use Carrier\Menu\ModuleRunner;
use Carrier\Session\Session;
use Carrier\Terminal\Terminal;
use Carrier\Terminal\Widgets\Picker;
use Tempest\Database\Direction;

/** The files in one area: Enter shows a file, D downloads it, U uploads one. */
final class FileList extends Module
{
    protected string $activity = 'Browsing files';

    public function __construct(
        private readonly FileDesk $desk,
        private readonly ModuleRunner $modules,
    ) {
    }

    public function handle(Session $session, Terminal $terminal, ?int $areaId = null): void
    {
        $area = $areaId !== null ? FileArea::get($areaId) : FileAreaSelect::current($session);

        if ($area === null || ! $session->can($area->acsList)) {
            $terminal->writeln("\r\n|12No file areas are open to you.|07")->pause();

            return;
        }

        $session->data['file_area_id'] = $area->key();
        $session->activity = 'Browsing ' . $area->name;
        $selected = 0;

        while (true) {
            $files = FileEntry::select()
                ->where('areaId = ? AND approved = ?', $area->key(), true)
                ->orderBy('createdAt', Direction::DESC)
                ->all();
            $this->header($terminal, $session, 'Files · ' . $area->name);

            if ($files === []) {
                $terminal->writeln('|07  No files here yet.');

                if ($session->can($area->acsUpload) && $terminal->confirm("\r\n|07  Upload the first one?", true)) {
                    $this->modules->run(FileUpload::class, $session, ['areaId' => $area->key()]);
                    continue;
                }

                return;
            }

            $terminal->writeln('|08  File                  Size  Date      DLs  Description');
            $rows = array_map(static fn (FileEntry $file) => sprintf(
                '  |15%s |07%6s |03%s |08%4d  |07%s',
                Fmt::cell($file->name, 20),
                FileName::size($file->size),
                $file->createdAt->format('m/d/y'),
                $file->downloads,
                Fmt::cell($file->summary(), 34),
            ), $files);

            $terminal->gotoXY(1, $terminal->info->rows)->write(
                '|08 Enter details  |07D|08 download  |07U|08 upload  |07Q|08 quit  |03' . Fmt::cell($this->desk->usage($session), 34),
            );
            $picker = new Picker($terminal, $rows, 4, $terminal->info->rows - 5, selected: $selected);
            $picked = $picker->run(['D', 'U']);
            $selected = $picker->selected;

            if ($picked === null) {
                return;
            }

            if (is_int($picked)) {
                $this->desk->details($session, $terminal, $area, $files[$picked]);
                continue;
            }

            if ($picked->isChar('D')) {
                $this->desk->download($session, $terminal, $area, $files[$picker->selected]);
                continue;
            }

            $this->modules->run(FileUpload::class, $session, ['areaId' => $area->key()]);
        }
    }
}
