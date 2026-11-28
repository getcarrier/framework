<?php

declare(strict_types=1);

namespace Carrier\Discovery;

use Carrier\Door\Door;
use Carrier\Door\DoorDefinition;
use Carrier\Door\DoorManager;
use Tempest\Discovery\Discovery;
use Tempest\Discovery\DiscoveryLocation;
use Tempest\Discovery\IsDiscovery;
use Tempest\Reflection\ClassReflector;

/** Finds modules marked #[Door] and offers them as door games. */
final class DoorDiscovery implements Discovery
{
    use IsDiscovery;

    public function __construct(private readonly DoorManager $doors)
    {
    }

    public function discover(DiscoveryLocation $location, ClassReflector $class): void
    {
        if ($attribute = $class->getAttribute(Door::class)) {
            $this->discoveryItems->add($location, DoorDefinition::fromAttribute($attribute, $class->getName()));
        }
    }

    public function apply(): void
    {
        foreach ($this->discoveryItems as $door) {
            $this->doors->register($door);
        }
    }
}
