<?php

declare(strict_types=1);

namespace Carrier\Art;

use Carrier\Carrier;
use Carrier\Config\BbsConfig;
use Carrier\Terminal\Encoding;
use Carrier\Terminal\TerminalInfo;
use Carrier\Theme\Theme;
use Tempest\Container\Singleton;

/**
 * Finds art files by name, ENiGMA style.
 *
 * "matrix" searches the user's theme, then its parents, then resources/art, for matrix.ans,
 * matrix.asc, matrix.pipe ... and picks at random among numbered variants (matrix1.ans,
 * matrix2.ans). A UTF-8 terminal prefers .utf8ans; "name.c132.ans" is preferred on a
 * terminal at least 132 columns wide. "matrix.ans" or a path is an exact match.
 */
#[Singleton]
final class ArtRepository
{
    public const array EXTENSIONS = ['utf8ans', 'ans', 'asc', 'pipe', 'txt', 'nfo', 'diz'];

    /** Extensions whose files are CP437; the rest are UTF-8. */
    public const array CP437 = ['ans', 'asc', 'nfo', 'diz'];

    /** @var list<string> directories searched after the theme */
    private readonly array $paths;

    public function __construct(BbsConfig $config)
    {
        $this->paths = [$config->resources('art'), Carrier::path('resources/art')];
    }

    public function find(string $name, Theme $theme, ?TerminalInfo $info = null): ?string
    {
        if (str_contains($name, '/') && is_file($name)) {
            return $name;
        }

        $name = basename($name);
        $hasExtension = in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), self::EXTENSIONS, true);

        foreach ([...$theme->artPaths(), ...$this->paths] as $dir) {
            if (! is_dir($dir)) {
                continue;
            }

            if ($hasExtension) {
                if (is_file("{$dir}/{$name}")) {
                    return "{$dir}/{$name}";
                }

                continue;
            }

            $candidates = $this->candidates($dir, $name);

            if ($candidates === []) {
                continue;
            }

            return $this->choose($candidates, $info);
        }

        return null;
    }

    /** @return list<string> */
    private function candidates(string $dir, string $name): array
    {
        $quoted = preg_quote(strtolower($name), '/');
        $pattern = '/^' . $quoted . '(\d*)(\.c\d+(x\d+)?)?\.(' . implode('|', self::EXTENSIONS) . ')$/';
        $found = [];

        foreach (scandir($dir) ?: [] as $file) {
            if (preg_match($pattern, strtolower($file))) {
                $found[] = "{$dir}/{$file}";
            }
        }

        return $found;
    }

    /** @param list<string> $candidates */
    private function choose(array $candidates, ?TerminalInfo $info): string
    {
        $cols = $info?->cols ?? 80;
        $utf8 = $info?->encoding === Encoding::Utf8;

        // Size variants: keep the widest that fits, else plain files.
        $sized = [];
        $plain = [];

        foreach ($candidates as $path) {
            if (preg_match('/\.c(\d+)(?:x\d+)?\.[a-z0-9]+$/i', $path, $m)) {
                if ((int) $m[1] <= $cols) {
                    $sized[(int) $m[1]][] = $path;
                }
            } else {
                $plain[] = $path;
            }
        }

        if ($sized !== []) {
            krsort($sized);
            $pool = array_first($sized);
        } else {
            $pool = $plain !== [] ? $plain : $candidates;
        }

        // Prefer files written for the terminal's encoding when there is a choice.
        $preferred = array_values(array_filter($pool, static fn (string $p) => str_ends_with(strtolower($p), '.utf8ans') === $utf8));
        $pool = $preferred !== [] ? $preferred : $pool;

        // Among one variant number, pick by extension order; then choose a variant at random.
        $byVariant = [];

        foreach ($pool as $path) {
            preg_match('/(\d*)(?:\.c\d+(?:x\d+)?)?\.([a-z0-9]+)$/i', basename($path), $m);
            $rank = array_search(strtolower($m[2]), self::EXTENSIONS, true);
            $variant = $m[1];

            if (! isset($byVariant[$variant]) || $rank < $byVariant[$variant][0]) {
                $byVariant[$variant] = [$rank, $path];
            }
        }

        return $byVariant[array_rand($byVariant)][1];
    }

    /** Read a file as UTF-8 with its SAUCE record, decoding CP437 files (control-byte glyphs included). */
    public static function load(string $path): ArtFile
    {
        $bytes = (string) file_get_contents($path);
        $sauce = Sauce::read($bytes);
        $content = Sauce::strip($bytes);
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $cp437 = in_array($extension, self::CP437, true);

        $text = $cp437
            ? \Carrier\Terminal\Cp437::decode($content, glyphs: true, keep: [0x08, 0x09, 0x0A, 0x0D, 0x1A, 0x1B])
            : (mb_check_encoding($content, 'UTF-8') ? $content : \Carrier\Terminal\Cp437::decode($content));

        return new ArtFile($path, $text, $sauce);
    }
}
