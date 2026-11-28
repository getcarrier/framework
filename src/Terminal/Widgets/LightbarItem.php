<?php

declare(strict_types=1);

namespace Carrier\Terminal\Widgets;

final readonly class LightbarItem
{
    public function __construct(
        public int $col,
        public int $row,
        public int $width,
        public string $label,
        public ?string $key = null,
        public ?string $normal = null,
        public ?string $focus = null,
    ) {
    }
}
