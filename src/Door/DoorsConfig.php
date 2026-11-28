<?php

declare(strict_types=1);

namespace Carrier\Door;

/** External doors (native ones are discovered from #[Door] attributes). */
final class DoorsConfig
{
    /** @param list<DoorDefinition> $doors */
    public function __construct(public array $doors = [])
    {
    }
}
