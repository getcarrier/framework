<?php

declare(strict_types=1);

namespace Carrier\Web;

use Attribute;

/**
 * Exposes a method on the web listener. Return an array (JSON), a string (HTML) or an Amp Response.
 *
 *   #[Get('/api/oneliners')]
 *   public function oneliners(): array { ... }
 */
#[Attribute(Attribute::TARGET_METHOD)]
final readonly class Get
{
    public function __construct(public string $path)
    {
    }
}
