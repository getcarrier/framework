<?php

declare(strict_types=1);

namespace Carrier\Discovery;

use Carrier\Menu\MenuRegistry;
use Carrier\Menu\Menus;
use Tempest\Discovery\Discovery;
use Tempest\Discovery\DiscoveryLocation;
use Tempest\Discovery\IsDiscovery;
use Tempest\Reflection\ClassReflector;

/** Finds classes implementing Menus; the registry asks them to define menus on first use. */
final class MenuDiscovery implements Discovery
{
    use IsDiscovery;

    public function __construct(private readonly MenuRegistry $menus)
    {
    }

    public function discover(DiscoveryLocation $location, ClassReflector $class): void
    {
        if ($class->implements(Menus::class) && $class->isInstantiable()) {
            $this->discoveryItems->add($location, $class->getName());
        }
    }

    public function apply(): void
    {
        foreach ($this->discoveryItems as $class) {
            $this->menus->addDefinitions($class);
        }
    }
}
