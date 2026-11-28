<?php

declare(strict_types=1);

namespace Carrier\Menu;

use Carrier\Session\Session;
use Tempest\Container\Container;

/**
 * Resolves a module from the container (constructor injection) and calls handle(),
 * passing $session, $terminal, $args and each argument by name.
 */
final readonly class ModuleRunner
{
    public function __construct(private Container $container)
    {
    }

    /**
     * @param class-string<Module> $module
     * @param array<string, mixed> $args
     */
    public function run(string $module, Session $session, array $args = [], ?string $activity = null): ?Next
    {
        $instance = $this->container->get($module);

        if (! $instance instanceof Module) {
            throw new \InvalidArgumentException("{$module} is not a " . Module::class);
        }

        $previous = $session->activity;
        $session->activity = $activity ?? ($instance->activity() !== '' ? $instance->activity() : $previous);

        try {
            $result = $this->container->invoke(
                [$instance, 'handle'],
                ...[...$args, 'session' => $session, 'terminal' => $session->terminal, 'args' => $args],
            );
        } finally {
            $session->activity = $previous;
        }

        return $result instanceof Next ? $result : null;
    }
}
