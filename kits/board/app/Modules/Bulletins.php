<?php

declare(strict_types=1);

namespace App\Modules;

use App\Support\Fmt;
use Carrier\Art\ArtPresenter;
use Carrier\Art\ArtRepository;
use Carrier\Menu\Module;
use Carrier\Session\Session;
use Carrier\Terminal\Terminal;
use Carrier\Terminal\Widgets\Picker;

/**
 * Bulletins are art/text files in resources/bulletins named like "01-house-rules.pipe".
 * The first line may be "Title: ..."; files changed since the caller's last visit are NEW.
 */
final class Bulletins extends Module
{
    protected string $activity = 'Reading bulletins';

    public function __construct(private readonly ArtPresenter $art)
    {
    }

    public function handle(Session $session, Terminal $terminal, bool $newOnly = false): void
    {
        $bulletins = self::all($session->config->resources('bulletins'));
        $since = (int) ($session->data['previous_login'] ?? 0);

        if ($newOnly) {
            foreach ($bulletins as $bulletin) {
                if ($bulletin['modified'] > $since) {
                    $this->show($session, $bulletin);
                }
            }

            return;
        }

        while (true) {
            $this->header($terminal, $session, 'Bulletins', 'bulletins');

            if ($bulletins === []) {
                $terminal->writeln('|07  No bulletins posted.')->pause();

                return;
            }

            $rows = array_map(static fn (array $b) => sprintf(
                '  |15%2d  |11%s %s |08%s',
                $b['number'],
                Fmt::cell($b['title'], 48),
                $b['modified'] > $since ? '|14NEW' : '   ',
                date('Y-m-d', $b['modified']),
            ), $bulletins);

            $picked = (new Picker($terminal, $rows, 4, min(count($rows), $terminal->info->rows - 6)))->run();

            if (! is_int($picked)) {
                return;
            }

            $this->show($session, $bulletins[$picked]);
        }
    }

    /** @param array{path: string, title: string} $bulletin */
    private function show(Session $session, array $bulletin): void
    {
        $file = ArtRepository::load($bulletin['path']);
        $text = preg_replace('/\A\s*Title:.*\R/i', '', $file->text) ?? $file->text;
        $this->art->showFile($session, new \Carrier\Art\ArtFile($file->path, $text, $file->sauce), ['pause' => 'page']);
    }

    /** @return list<array{number: int, title: string, path: string, modified: int}> */
    public static function all(string $directory): array
    {
        $bulletins = [];

        foreach (glob($directory . '/*') ?: [] as $path) {
            if (! preg_match('/^(\d+)[-_ ]?(.*)\.(pipe|ans|asc|txt)$/i', basename($path), $m)) {
                continue;
            }

            $first = (string) strtok((string) file_get_contents($path), "\n");
            $title = preg_match('/^\s*Title:\s*(.+)$/i', $first, $t) ? trim($t[1]) : ucwords(str_replace(['-', '_'], ' ', $m[2]));
            $bulletins[] = ['number' => (int) $m[1], 'title' => $title, 'path' => $path, 'modified' => (int) filemtime($path)];
        }

        usort($bulletins, static fn (array $a, array $b) => $a['number'] <=> $b['number']);

        return $bulletins;
    }
}
