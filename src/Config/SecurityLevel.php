<?php

declare(strict_types=1);

namespace Carrier\Config;

/** A named access level and its daily time allowance in minutes (0 = unlimited). */
final readonly class SecurityLevel
{
    public function __construct(
        public string $name,
        public int $minutes,
    ) {
    }
}
