<?php

declare(strict_types=1);

namespace Carrier\Art;

use Carrier\Terminal\Attr;

/**
 * Finds ENiGMA-style view markers (%TL1, %ET2, %VM1 ...) in a rendered canvas,
 * records where they are and blanks them out.
 *
 * A marker's width runs on over any fill characters directly after it (_ . ░ ▒ ·),
 * so "%ET1__________" is a ten-plus-four wide field. A marker repeated straight after itself
 * in a second colour (%ET1%ET1) sets the focus colour.
 */
final class ViewExtractor
{
    private const string FILL = '_.░▒·';

    /** @return array<string, View> id => view */
    public static function extract(Canvas $canvas, int $offsetRow = 0): array
    {
        $views = [];
        $height = $canvas->height();

        for ($y = 0; $y < $height; $y++) {
            $text = $canvas->text($y);

            if (! str_contains($text, '%')) {
                continue;
            }

            preg_match_all('/%([A-Z]{2})(\d{1,3})/u', $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

            foreach ($matches as $match) {
                $x = mb_strlen(substr($text, 0, $match[0][1]));
                $markerLength = mb_strlen($match[0][0]);
                $id = $match[1][0] . (int) $match[2][0];
                $attr = Attr::fromPacked($canvas->attr($x, $y));

                if (isset($views[$id])) {
                    $first = $views[$id];
                    $views[$id] = new View($first->id, $first->type, $first->number, $first->col, $first->row, $first->width + $markerLength, $first->attr, $attr, $first->fill);
                    self::blank($canvas, $x, $y, $markerLength, $first->fill, $first->attr->pack());
                    continue;
                }

                $fill = ' ';
                $width = $markerLength;
                $next = $canvas->char($x + $markerLength, $y);

                if (mb_strpos(self::FILL, $next) !== false) {
                    $fill = $next;

                    while ($x + $width < $canvas->width && $canvas->char($x + $width, $y) === $fill) {
                        $width++;
                    }
                }

                // Placeholder fill (_ .) is cleared with the marker; visual fill (░ ▒) stays.
                self::blank($canvas, $x, $y, $fill === '_' || $fill === '.' ? $width : $markerLength, $fill, $attr->pack());
                $views[$id] = new View($id, $match[1][0], (int) $match[2][0], $x + 1, $y + 1 + $offsetRow, $width, $attr, null, $fill);
            }
        }

        return $views;
    }

    private static function blank(Canvas $canvas, int $x, int $y, int $length, string $fill, int $attr): void
    {
        for ($i = 0; $i < $length; $i++) {
            $canvas->put($x + $i, $y, $fill === '_' || $fill === '.' ? ' ' : $fill, $attr);
        }
    }
}
