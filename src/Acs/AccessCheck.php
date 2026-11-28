<?php

declare(strict_types=1);

namespace Carrier\Acs;

use Attribute;

/**
 * Registers a method as an ACS code. It receives $session, $number (the digits after the
 * code, or null) and $list (the [bracketed,values]) by name and returns a bool.
 *
 *   #[AccessCheck('NM')]
 *   public function hasMail(Session $session, ?int $number): bool { ... }
 */
#[Attribute(Attribute::TARGET_METHOD)]
final readonly class AccessCheck
{
    public function __construct(public string $code)
    {
    }
}
