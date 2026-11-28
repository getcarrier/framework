<?php

declare(strict_types=1);

namespace Carrier\Web;

use Tempest\Container\Singleton;
use Tempest\Reflection\MethodReflector;

/** Routes for the web listener, filled by discovery of #[Get] methods. */
#[Singleton]
final class WebRoutes
{
    /** @var list<array{string, string, MethodReflector}> */
    private array $routes = [];

    public function add(string $method, string $path, MethodReflector $handler): void
    {
        $this->routes[] = [$method, $path, $handler];
    }

    /** @return list<array{string, string, MethodReflector}> */
    public function all(): array
    {
        return $this->routes;
    }
}
