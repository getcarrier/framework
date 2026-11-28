<?php

declare(strict_types=1);

namespace Carrier\Menu;

use Carrier\Art\Screen;
use Carrier\Terminal\Widgets\LightbarItem;

/** How a menu was drawn, so input knows where the lightbar items are. */
final readonly class MenuLayout
{
    /**
     * @param list<LightbarItem> $items
     * @param list<MenuOption> $visible options shown (lightbar order)
     * @param list<MenuOption> $options every usable option, hidden and global included
     */
    public function __construct(
        public string $style,
        public ?Screen $screen,
        public array $items,
        public array $visible,
        public array $options,
    ) {
    }
}
