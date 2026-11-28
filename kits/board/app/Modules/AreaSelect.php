<?php

declare(strict_types=1);

namespace App\Modules;

use App\Models\Conference;
use App\Models\MessageArea;
use App\Support\Fmt;
use Carrier\Menu\Module;
use Carrier\Session\Session;
use Carrier\Terminal\Terminal;
use Carrier\Terminal\Widgets\Picker;

/** Pick the current message area (conferences > areas) with unread counts. */
final class AreaSelect extends Module
{
    protected string $activity = 'Choosing a message area';

    public function handle(Session $session, Terminal $terminal): ?MessageArea
    {
        $areas = self::readable($session);

        if ($areas === []) {
            $terminal->writeln("\r\n|12No message areas are open to you.|07")->pause();

            return null;
        }

        $conferences = self::conferences();
        $userId = $session->user()->key();
        $this->header($terminal, $session, 'Message areas', 'areas');
        $terminal->writeln('|08  Conference       Area                          Msgs  New  Description');
        $rows = [];
        $current = 0;

        foreach ($areas as $i => $area) {
            $new = $area->unreadFor($userId);
            $rows[] = sprintf(
                '  |03%s |11%s |07%4d %s |08%s',
                Fmt::cell($conferences[$area->conferenceId]->name ?? '', 16),
                Fmt::cell($area->name, 29),
                $area->messageCount(),
                $new > 0 ? sprintf('|14%4d', $new) : '|08   -',
                Fmt::cell($area->description, 22),
            );

            if (($session->data['area_id'] ?? null) === $area->key()) {
                $current = $i;
            }
        }

        $picked = new Picker($terminal, $rows, 5, min(count($rows), $terminal->info->rows - 6), selected: $current)->run();

        if (! is_int($picked)) {
            return null;
        }

        $session->data['area_id'] = $areas[$picked]->key();

        return $areas[$picked];
    }

    /** @return list<MessageArea> areas the caller may read, in conference order */
    public static function readable(Session $session): array
    {
        $areas = [];

        foreach (Conference::select()->orderBy('sort')->orderBy('id')->all() as $conference) {
            if (! $session->can($conference->acsRead)) {
                continue;
            }

            foreach (MessageArea::select()->where('conferenceId = ?', $conference->id->value)->orderBy('sort')->orderBy('id')->all() as $area) {
                if ($session->can($area->acsRead)) {
                    $areas[] = $area;
                }
            }
        }

        return $areas;
    }

    /** @return array<int, Conference> */
    public static function conferences(): array
    {
        $byId = [];

        foreach (Conference::all() as $conference) {
            $byId[(int) $conference->id->value] = $conference;
        }

        return $byId;
    }

    public static function current(Session $session): ?MessageArea
    {
        $id = $session->data['area_id'] ?? null;

        foreach (self::readable($session) as $area) {
            if ($id === null || $area->key() === $id) {
                $session->data['area_id'] = $area->key();

                return $area;
            }
        }

        return null;
    }
}
