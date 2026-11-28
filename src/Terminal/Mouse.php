<?php

declare(strict_types=1);

namespace Carrier\Terminal;

/**
 * A mouse or touch report in SGR form (CSI < button ; col ; row M|m), sent by terminals once
 * mouse tracking is on. xterm.js (the web terminal) reports taps as left clicks.
 */
final readonly class Mouse
{
    private const int MODIFIERS = 4 | 8 | 16; // shift, meta, control

    public function __construct(
        public int $button,
        public int $col,
        public int $row,
        public bool $pressed,
        public string $raw = '',
    ) {
    }

    /** A left-button press (or a tap), whatever modifier keys were held. */
    public function isClick(): bool
    {
        return $this->pressed && ($this->button & ~self::MODIFIERS) === 0;
    }

    public function isWheelUp(): bool
    {
        return ($this->button & ~self::MODIFIERS) === 64;
    }

    public function isWheelDown(): bool
    {
        return ($this->button & ~self::MODIFIERS) === 65;
    }
}
