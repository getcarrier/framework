<?php

declare(strict_types=1);

namespace Carrier\Art;

use Carrier\Session\Session;
use Carrier\Terminal\Ansi;

/**
 * Draws named art for a session: find, substitute MCI codes, render, pull out views, send.
 */
#[\Tempest\Container\Singleton]
final readonly class ArtPresenter
{
    public function __construct(
        private ArtRepository $repository,
        private Mci $mci,
    ) {
    }

    public function exists(Session $session, string $name): bool
    {
        return $this->repository->find($name, $session->theme(), $session->terminal->info) !== null;
    }

    /**
     * @param array{cls?: bool, pause?: bool|string, baud?: int, mci?: array<string, string>, row?: int} $options
     *   cls   clear first (default true)
     *   pause false, true / 'end' (pause after), or 'page' (pause every screenful)
     *   baud  emulate a line speed while drawing (overrides the user's setting)
     *   mci   extra one-off display codes
     *   row   draw starting at this screen row instead of the top (no clear)
     */
    public function show(Session $session, string $name, array $options = []): ?Screen
    {
        $path = $this->repository->find($name, $session->theme(), $session->terminal->info);

        if ($path === null) {
            return null;
        }

        return $this->showFile($session, ArtRepository::load($path), $options);
    }

    public function showFile(Session $session, ArtFile $file, array $options = []): Screen
    {
        $terminal = $session->terminal;
        if ($file->isCp437()) {
            // Drawn art: values go where the codes sit, so the picture keeps its shape.
            $canvas = $file->canvas();
            $this->mci->fill($canvas, $session, $options['mci'] ?? []);
        } else {
            // Flowing text (.pipe, .txt): substitute inline.
            $canvas = $file->canvas($this->mci->substitute($file->text, $session, $options['mci'] ?? []));
        }

        $canvas->trim();
        $startRow = (int) ($options['row'] ?? 1);
        $views = ViewExtractor::extract($canvas, $startRow - 1);
        $screen = new Screen($canvas, $views, $file);

        $baud = $terminal->baud;

        if (isset($options['baud'])) {
            $terminal->baud = (int) $options['baud'];
        }

        try {
            if ($options['row'] ?? false) {
                $terminal->gotoXY(1, $startRow);
            } elseif ($options['cls'] ?? true) {
                $terminal->cls();
            }

            $pause = $options['pause'] ?? false;
            $height = $canvas->height();
            $colors = $terminal->colors();
            $cols = $terminal->info->cols;

            if ($pause === 'page' && $height >= $terminal->info->rows && $views === []) {
                $page = $terminal->info->rows - 1;

                for ($from = 0; $from < $height; $from += $page) {
                    $terminal->raw(CanvasRenderer::ansi($canvas, $cols, $colors, $from, min($height, $from + $page)) . "\r\n");

                    if ($from + $page < $height) {
                        $terminal->pause();
                    }
                }
            } else {
                $terminal->raw(CanvasRenderer::ansi($canvas, $cols, $colors));
            }

            $terminal->attr->reset();
            $terminal->raw(Ansi::RESET);

            if ($pause === true || $pause === 'end' || $pause === 'page') {
                $terminal->raw("\r\n");
                $terminal->pause();
            }
        } finally {
            $terminal->baud = $baud;
        }

        return $screen;
    }
}
