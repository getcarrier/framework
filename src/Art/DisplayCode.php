<?php

declare(strict_types=1);

namespace Carrier\Art;

use Attribute;

/**
 * Registers a method as an MCI display code, usable as %XX in art and |XX in strings.
 * The method may take the Session (by name: $session) and any injectable service.
 *
 *   #[DisplayCode('NM')]
 *   public function newMail(Session $session): int { ... }
 */
#[Attribute(Attribute::TARGET_METHOD)]
final readonly class DisplayCode
{
    public function __construct(public string $code)
    {
    }
}
