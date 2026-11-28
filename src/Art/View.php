<?php

declare(strict_types=1);

namespace Carrier\Art;

use Carrier\Terminal\Attr;

/**
 * A view placeholder found in art: %ET1 is edit-text field 1, %VM1 a vertical lightbar, etc.
 * Coordinates are 1-based screen positions (after the art is drawn from the top-left).
 */
final readonly class View
{
    public function __construct(
        public string $id,
        public string $type,
        public int $number,
        public int $col,
        public int $row,
        public int $width,
        public Attr $attr,
        public ?Attr $focusAttr = null,
        public string $fill = ' ',
    ) {
    }

    /** Pipe codes for the view's colour, e.g. "|15|17". */
    public function color(bool $focus = false): string
    {
        $attr = $focus ? ($this->focusAttr ?? $this->attr) : $this->attr;

        return sprintf('|%02d|%02d', $attr->fg, 16 + ($attr->bg & 7));
    }
}
