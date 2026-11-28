<?php

declare(strict_types=1);

namespace Carrier\Menu;

/**
 * A class that defines menus. Every implementation is discovered and asked to define its
 * menus the first time menus are needed.
 */
interface Menus
{
    public function define(MenuRegistry $menus): void;
}
