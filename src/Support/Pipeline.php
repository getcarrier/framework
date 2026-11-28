<?php

declare(strict_types=1);

namespace Carrier\Support;

use Tempest\Container\Container;

/**
 * Sends a value through middleware classes, each with handle($value, Closure $next).
 */
final readonly class Pipeline
{
    public function __construct(private Container $container)
    {
    }

    /** @param list<class-string|object> $pipes */
    public function process(mixed $passable, array $pipes, \Closure $destination): mixed
    {
        $pipeline = array_reduce(
            array_reverse($pipes),
            fn (\Closure $next, string|object $pipe) => function (mixed $passable) use ($next, $pipe): mixed {
                $instance = is_string($pipe) ? $this->container->get($pipe) : $pipe;

                return $instance instanceof \Closure ? $instance($passable, $next) : $instance->handle($passable, $next);
            },
            $destination,
        );

        return $pipeline($passable);
    }
}
