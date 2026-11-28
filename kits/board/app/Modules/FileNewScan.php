<?php

declare(strict_types=1);

namespace App\Modules;

use App\Models\FileArea;
use App\Models\FileEntry;
use App\Support\FileDesk;
use App\Support\Fmt;
use Carrier\Files\FileName;
use Carrier\Menu\Module;
use Carrier\Session\Session;
use Carrier\Terminal\Terminal;
use Carrier\Terminal\Widgets\Picker;
use DateTimeImmutable;
use Tempest\Database\Direction;

/** Files added since the caller's last scan, across every area they can list. */
final class FileNewScan extends Module
{
    protected string $activity = 'Scanning for new files';

    public function __construct(private readonly FileDesk $desk)
    {
    }

    public function handle(Session $session, Terminal $terminal): void
    {
        $user = $session->user();
        $since = $user->setting('files_scanned_at');
        $areas = [];

        foreach (FileAreaSelect::listable($session) as $area) {
            $areas[$area->key()] = $area;
        }

        $files = $areas === [] ? [] : array_values(array_filter(
            FileEntry::select()
                ->where('approved = ? AND createdAt > ?', true, is_string($since) ? $since : '1970-01-01 00:00:00')
                ->orderBy('createdAt', Direction::DESC)
                ->all(),
            static fn (FileEntry $file) => isset($areas[$file->areaId]),
        ));

        $user->putSetting('files_scanned_at', (new DateTimeImmutable())->format('Y-m-d H:i:s'));
        $user->save();

        if ($files === []) {
            $terminal->writeln("\r\n|07No new files since your last scan.")->pause();

            return;
        }

        while (true) {
            $this->header($terminal, $session, sprintf('New files · %d since your last scan', count($files)));
            $terminal->writeln('|08  Area             File                  Size  Date      Description');
            $rows = array_map(static fn (FileEntry $file) => sprintf(
                '  |03%s |15%s |07%6s |03%s |07%s',
                Fmt::cell($areas[$file->areaId]->name, 16),
                Fmt::cell($file->name, 20),
                FileName::size($file->size),
                $file->createdAt->format('m/d/y'),
                Fmt::cell($file->summary(), 20),
            ), $files);

            $terminal->gotoXY(1, $terminal->info->rows)->write('|08 Enter details  |07D|08 download  |07Q|08 done');
            $picker = new Picker($terminal, $rows, 4, $terminal->info->rows - 5);
            $picked = $picker->run(['D']);

            if ($picked === null) {
                return;
            }

            $file = $files[$picker->selected];

            if (is_int($picked)) {
                $this->desk->details($session, $terminal, $areas[$file->areaId], $file);
            } else {
                $this->desk->download($session, $terminal, $areas[$file->areaId], $file);
            }
        }
    }
}
