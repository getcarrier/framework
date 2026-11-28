<?php

declare(strict_types=1);

namespace Carrier\Discovery;

use Carrier\Art\DisplayCode;
use Carrier\Art\Mci;
use Carrier\Session\Session;
use Tempest\Container\Container;
use Tempest\Discovery\Discovery;
use Tempest\Discovery\DiscoveryLocation;
use Tempest\Discovery\IsDiscovery;
use Tempest\Reflection\ClassReflector;

/** Finds #[DisplayCode] methods and registers them with the MCI registry. */
final class DisplayCodeDiscovery implements Discovery
{
    use IsDiscovery;

    public function __construct(
        private readonly Mci $mci,
        private readonly Container $container,
    ) {
    }

    public function discover(DiscoveryLocation $location, ClassReflector $class): void
    {
        foreach ($class->getPublicMethods() as $method) {
            if ($attribute = $method->getAttribute(DisplayCode::class)) {
                $this->discoveryItems->add($location, [$attribute->code, $method]);
            }
        }
    }

    public function apply(): void
    {
        foreach ($this->discoveryItems as [$code, $method]) {
            $this->mci->register($code, fn (Session $session) => $this->container->invoke($method, session: $session));
        }
    }
}
