<?php

declare(strict_types=1);

namespace App\Modules;

use App\Models\FileArea;
use App\Models\FileEntry;
use App\Support\FileDesk;
use App\Support\Fmt;
use Carrier\Acs\Acs;
use Carrier\Files\FileName;
use Carrier\Files\FilesConfig;
use Carrier\Files\Storage\StoreException;
use Carrier\Files\Storage\StorePath;
use Carrier\Menu\Module;
use Carrier\Session\Session;
use Carrier\Terminal\PipeCodes;
use Carrier\Terminal\Terminal;
use Carrier\Terminal\Widgets\Picker;

/** Sysop file tools: approve or delete uploads, and create file areas. */
final class SysopFiles extends Module
{
    protected string $activity = 'Sysop console';

    public function __construct(
        private readonly FilesConfig $config,
        private readonly FileDesk $desk,
        private readonly Acs $acs,
    ) {
    }

    public function handle(Session $session, Terminal $terminal, string $tool = 'approve'): void
    {
        match ($tool) {
            'area' => $this->area($terminal),
            default => $this->approve($session, $terminal),
        };
    }

    private function approve(Session $session, Terminal $terminal): void
    {
        while (true) {
            $areas = [];

            foreach (FileArea::all() as $area) {
                $areas[$area->key()] = $area;
            }

            $pending = array_values(array_filter(
                FileEntry::select()->where('approved = ?', false)->orderBy('createdAt')->all(),
                static fn (FileEntry $file) => isset($areas[$file->areaId]),
            ));
            $this->header($terminal, $session, sprintf('Uploads to approve · %d', count($pending)));

            if ($pending === []) {
                $terminal->writeln('|07  Nothing waiting.')->pause();

                return;
            }

            $terminal->writeln('|08  Area             File                  Size  From             Description');
            $rows = array_map(static fn (FileEntry $file) => sprintf(
                '  |03%s |15%s |07%6s |11%s |07%s',
                Fmt::cell($areas[$file->areaId]->name, 16),
                Fmt::cell($file->name, 20),
                FileName::size($file->size),
                Fmt::cell($file->uploaderHandle, 16),
                Fmt::cell($file->summary(), 16),
            ), $pending);
            $terminal->gotoXY(1, $terminal->info->rows)->write('|08 Enter details  |07A|08 approve  |07X|08 delete  |07Q|08 quit');
            $picker = new Picker($terminal, $rows, 4, $terminal->info->rows - 5);
            $picked = $picker->run(['A', 'X']);

            if ($picked === null) {
                return;
            }

            $file = $pending[$picker->selected];
            $area = $areas[$file->areaId];
            $action = is_int($picked)
                ? $this->desk->details($session, $terminal, $area, $file, 'AX', '[|15A|08]pprove [|15X|08] delete ')
                : $picked->upper();

            if ($action === 'A') {
                $file->approved = true;
                $file->save();
            } elseif ($action === 'X' && $terminal->confirm("\r\n|07Delete |15" . PipeCodes::escape($file->name) . '|07 for good?', false)) {
                try {
                    $this->config->store($area->store)->delete($area->pathFor($file->name));
                } catch (StoreException $e) {
                    $terminal->writeln('|12' . PipeCodes::escape($e->getMessage()) . '|07')->pause();

                    continue;
                }

                $file->delete();
            }
        }
    }

    private function area(Terminal $terminal): void
    {
        $terminal->cls()->writeln('|00|23 New file area |07|16')->writeln();

        foreach (FileArea::select()->orderBy('sort')->all() as $area) {
            $terminal->writeln(sprintf('  |15%s |07%s |08%s:%s', str_pad($area->key, 12), Fmt::cell($area->name, 30), $area->store, $area->folder));
        }

        $key = strtolower(trim((string) $terminal->ask("\r\n|03Area key |08» |15", 24, allow: 'a-zA-Z0-9_-', escapable: true)));

        if ($key === '') {
            return;
        }

        if (FileArea::count()->where('key = ?', $key)->execute() > 0) {
            $terminal->writeln("\r\n|12That key is taken.|07")->pause();

            return;
        }

        $name = trim((string) $terminal->ask("\r\n|03Area name |08» |15", 48)) ?: ucfirst($key);
        $description = trim((string) $terminal->ask("\r\n|03Description |08» |15", 120));
        $stores = implode(', ', array_unique(['local', ...array_keys($this->config->stores)]));
        $store = trim((string) $terminal->ask("\r\n|03Store |08({$stores}) » |15", 32, default: 'local'));
        $folder = trim((string) $terminal->ask("\r\n|03Folder in the store |08» |15", 128, default: $key));
        $upload = trim((string) $terminal->ask("\r\n|03Who may upload? |08(ACS) » |15", 60, default: 'SL20'));

        try {
            $this->config->store($store);
            $folder = StorePath::normalize($folder);
        } catch (\InvalidArgumentException $e) {
            $terminal->writeln("\r\n|12" . PipeCodes::escape($e->getMessage()) . '|07')->pause();

            return;
        }

        if (($error = $this->acs->validate($upload)) !== null) {
            $terminal->writeln("\r\n|12" . PipeCodes::escape($error) . '|07')->pause();

            return;
        }

        FileArea::create(
            key: $key,
            name: $name,
            description: $description !== '' ? $description : null,
            store: $store,
            folder: $folder,
            acsUpload: $upload,
            sort: 99,
        );
        $terminal->writeln("\r\n|10File area created.|07");
        \Amp\delay(0.7);
    }
}
