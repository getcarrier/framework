<?php

declare(strict_types=1);

namespace Carrier\Terminal;

enum Encoding: string
{
    case Utf8 = 'utf8';
    case Cp437 = 'cp437';

    public function label(): string
    {
        return match ($this) {
            self::Utf8 => 'UTF-8',
            self::Cp437 => 'CP437',
        };
    }
}
