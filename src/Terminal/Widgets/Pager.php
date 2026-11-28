<?php

declare(strict_types=1);

namespace Carrier\Terminal\Widgets;

use Carrier\Terminal\Terminal;

/**
 * Classic "More?" paging for long output: one screenful, then [Y]es / [N]o / [C]ontinuous.
 */
final class Pager
{
    /**
     * @param iterable<string> $lines pipe-coded lines
     * @return bool false when the caller stopped early
     */
    public static function show(Terminal $terminal, iterable $lines, int $usedRows = 0, bool $pauseAtEnd = true): bool
    {
        $page = max(4, $terminal->info->rows - 2);
        $count = $usedRows;
        $continuous = false;

        foreach ($lines as $line) {
            $terminal->writeln($line);

            if (! $continuous && ++$count >= $page) {
                $terminal->write('|08[|15M|07ore? |15Y|08/|07n|08/|07c|08]|07 ');
                $answer = $terminal->hotkey("YNCQ\r");
                $terminal->raw("\r\e[K");

                if ($answer === 'N' || $answer === 'Q') {
                    return false;
                }

                $continuous = $answer === 'C';
                $count = 0;
            }
        }

        if ($pauseAtEnd) {
            $terminal->pause();
        }

        return true;
    }

    /**
     * Word-wrap text to a width, keeping blank lines.
     *
     * @return list<string>
     */
    public static function wrap(string $text, int $width = 79): array
    {
        $lines = [];

        foreach (preg_split('/\r\n|\r|\n/', $text) ?: [] as $paragraph) {
            if ($paragraph === '') {
                $lines[] = '';
                continue;
            }

            $current = '';

            foreach (preg_split('/(\s+)/u', $paragraph, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [] as $word) {
                if (mb_strwidth($current . $word) > $width) {
                    if ($current !== '') {
                        $lines[] = rtrim($current);
                    }

                    $current = ltrim($word);

                    while (mb_strwidth($current) > $width) {
                        $lines[] = mb_strimwidth($current, 0, $width);
                        $current = mb_substr($current, mb_strlen(mb_strimwidth($current, 0, $width)));
                    }
                } else {
                    $current .= $word;
                }
            }

            $lines[] = rtrim($current);
        }

        return $lines;
    }
}
