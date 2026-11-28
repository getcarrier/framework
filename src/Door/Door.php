<?php

declare(strict_types=1);

namespace Carrier\Door;

use Attribute;

/**
 * Marks a module as a door game; it is listed in door menus automatically.
 *
 *   #[Door('glowcrawl', title: 'Glowcrawl', acs: 'SL20')]
 *   final class Glowcrawl extends Module { ... }
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class Door
{
    public function __construct(
        public string $name,
        public string $title,
        public string $description = '',
        public ?string $acs = null,
        public int $maxNodes = 0,
        public int $minMinutes = 0,
        public int $order = 0,
    ) {
    }
}
