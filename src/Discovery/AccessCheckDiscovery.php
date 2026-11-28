<?php

declare(strict_types=1);

namespace Carrier\Discovery;

use Carrier\Acs\AccessCheck;
use Carrier\Acs\Acs;
use Carrier\Session\Session;
use Tempest\Container\Container;
use Tempest\Discovery\Discovery;
use Tempest\Discovery\DiscoveryLocation;
use Tempest\Discovery\IsDiscovery;
use Tempest\Reflection\ClassReflector;

/** Finds #[AccessCheck] methods and registers them as ACS codes. */
final class AccessCheckDiscovery implements Discovery
{
    use IsDiscovery;

    public function __construct(
        private readonly Acs $acs,
        private readonly Container $container,
    ) {
    }

    public function discover(DiscoveryLocation $location, ClassReflector $class): void
    {
        foreach ($class->getPublicMethods() as $method) {
            if ($attribute = $method->getAttribute(AccessCheck::class)) {
                $this->discoveryItems->add($location, [$attribute->code, $method]);
            }
        }
    }

    public function apply(): void
    {
        foreach ($this->discoveryItems as [$code, $method]) {
            $this->acs->extend($code, fn (Session $session, ?int $number, array $list): bool => (bool) $this->container->invoke(
                $method,
                session: $session,
                number: $number,
                list: $list,
            ));
        }
    }
}
