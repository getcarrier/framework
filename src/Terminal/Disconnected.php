<?php

declare(strict_types=1);

namespace Carrier\Terminal;

/** Thrown from input calls once the caller is gone (hang-up, idle timeout, kick). */
final class Disconnected extends \RuntimeException
{
    public static function hangup(): self
    {
        return new self('NO CARRIER');
    }

    public static function idle(): self
    {
        return new self('Idle timeout');
    }
}
