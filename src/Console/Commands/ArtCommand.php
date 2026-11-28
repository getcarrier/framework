<?php

declare(strict_types=1);

namespace Carrier\Console\Commands;

use Carrier\Art\ArtRepository;
use Carrier\Art\CanvasRenderer;
use Carrier\Terminal\ColorMode;
use Carrier\Art\Mci;
use Carrier\Art\ViewExtractor;
use Carrier\Config\BbsConfig;
use Carrier\Theme\ThemeManager;
use Tempest\Console\ConsoleArgument;
use Tempest\Console\ConsoleCommand;
use Tempest\Console\ExitCode;
use Tempest\Console\HasConsole;

final class ArtCommand
{
    use HasConsole;

    public function __construct(
        private readonly ArtRepository $repository,
        private readonly ThemeManager $themes,
        private readonly BbsConfig $config,
    ) {
    }

    #[ConsoleCommand(
        'art:show',
        description: 'Render an art file or named theme art in this terminal, or to HTML',
    )]
    public function show(
        #[ConsoleArgument(description: 'File path or art name, e.g. matrix')] string $art,
        string $theme = 'default',
        ?string $html = null,
        #[ConsoleArgument(description: 'Emulate a line speed in bps')] int $baud = 0,
    ): ExitCode {
        $path = is_file($art) ? $art : $this->repository->find($art, $this->themes->get($theme));

        if ($path === null) {
            $this->error("No art named {$art}.");

            return ExitCode::ERROR;
        }

        $canvas = ArtRepository::load($path)->canvas();
        Mci::fillCanvas($canvas, fn (string $code): ?string => match ($code) {
            'BN' => $this->config->name,
            'SN' => $this->config->sysop,
            'BT' => $this->config->tagline,
            'BL' => $this->config->location,
            default => null,
        });
        $canvas->trim();

        if ($html !== null) {
            file_put_contents($html, '<!doctype html><meta charset="utf-8"><style>body{background:#000}pre{font:16px/1 monospace}</style>' . CanvasRenderer::html($canvas));
            $this->writeln("Wrote {$html}");

            return ExitCode::SUCCESS;
        }

        $output = CanvasRenderer::ansi($canvas, 400, ColorMode::detect((string) getenv('TERM'), getenv('COLORTERM') ?: null)) . "\n";

        foreach ($baud > 0 ? str_split($output, max(1, intdiv($baud, 300))) : [$output] as $chunk) {
            fwrite(STDOUT, $chunk);

            if ($baud > 0) {
                usleep(33_333);
            }
        }

        return ExitCode::SUCCESS;
    }

    #[ConsoleCommand(
        'art:info',
        description: 'Show the SAUCE record and view placeholders of an art file',
    )]
    public function info(string $file): void
    {
        $art = ArtRepository::load($file);
        $sauce = $art->sauce;

        if ($sauce === null) {
            $this->writeln('No SAUCE record.');
        } else {
            foreach ([
                'Title' => $sauce->title, 'Author' => $sauce->author, 'Group' => $sauce->group, 'Date' => $sauce->date,
                'Size' => "{$sauce->tinfo1} x {$sauce->tinfo2}", 'Type' => "{$sauce->dataType}/{$sauce->fileType}",
                'iCE colours' => $sauce->iceColors() ? 'yes' : 'no', 'Font' => $sauce->font, 'Comments' => implode(' / ', $sauce->comments),
            ] as $key => $value) {
                $this->keyValue($key, (string) $value);
            }
        }

        $canvas = $art->canvas();
        $views = ViewExtractor::extract($canvas);
        $this->writeln(sprintf('Rendered %d rows at %d columns.', $canvas->height(), $canvas->width));

        foreach ($views as $view) {
            $this->writeln(sprintf('  %-5s col %-3d row %-3d width %d', $view->id, $view->col, $view->row, $view->width));
        }
    }
}
