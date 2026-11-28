<?php

declare(strict_types=1);

namespace App\Modules;

use App\Models\FileArea;
use App\Support\Fmt;
use Carrier\Menu\Module;
use Carrier\Session\Session;
use Carrier\Terminal\Terminal;
use Carrier\Terminal\Widgets\Picker;

/** Pick the current file area, with file counts. */
final class FileAreaSelect extends Module
{
    protected string $activity = 'Choosing a file area';

    public function handle(Session $session, Terminal $terminal): ?FileArea
    {
        $areas = self::listable($session);

        if ($areas === []) {
            $terminal->writeln("\r\n|12No file areas are open to you.|07")->pause();

            return null;
        }

        $this->header($terminal, $session, 'File areas', 'fileareas');
        $terminal->writeln('|08  Area                          Files  Description');
        $current = 0;
        $rows = [];

        foreach ($areas as $i => $area) {
            $rows[] = sprintf('  |11%s |07%5d  |08%s', Fmt::cell($area->name, 29), $area->fileCount(), Fmt::cell($area->description, 40));

            if (($session->data['file_area_id'] ?? null) === $area->key()) {
                $current = $i;
            }
        }

        $picked = new Picker($terminal, $rows, 4, min(count($rows), $terminal->info->rows - 5), selected: $current)->run();

        if (! is_int($picked)) {
            return null;
        }

        $session->data['file_area_id'] = $areas[$picked]->key();

        return $areas[$picked];
    }

    /** @return list<FileArea> areas the caller may list */
    public static function listable(Session $session): array
    {
        return array_values(array_filter(
            FileArea::select()->orderBy('sort')->orderBy('id')->all(),
            static fn (FileArea $area) => $session->can($area->acsList),
        ));
    }

    public static function current(Session $session): ?FileArea
    {
        $id = $session->data['file_area_id'] ?? null;

        foreach (self::listable($session) as $area) {
            if ($id === null || $area->key() === $id) {
                $session->data['file_area_id'] = $area->key();

                return $area;
            }
        }

        return null;
    }
}
