<?php

declare(strict_types=1);

namespace Carrier\Discovery;

use Carrier\Web\Get;
use Carrier\Web\WebRoutes;
use Tempest\Discovery\Discovery;
use Tempest\Discovery\DiscoveryLocation;
use Tempest\Discovery\IsDiscovery;
use Tempest\Reflection\ClassReflector;

/** Finds #[Get] methods for the web listener. */
final class WebRouteDiscovery implements Discovery
{
    use IsDiscovery;

    public function __construct(private readonly WebRoutes $routes)
    {
    }

    public function discover(DiscoveryLocation $location, ClassReflector $class): void
    {
        foreach ($class->getPublicMethods() as $method) {
            if ($attribute = $method->getAttribute(Get::class)) {
                $this->discoveryItems->add($location, [$attribute->path, $method]);
            }
        }
    }

    public function apply(): void
    {
        foreach ($this->discoveryItems as [$path, $method]) {
            $this->routes->add('GET', $path, $method);
        }
    }
}
