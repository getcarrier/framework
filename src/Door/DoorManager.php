<?php

declare(strict_types=1);

namespace Carrier\Door;

use Carrier\Art\ArtPresenter;
use Carrier\Log\Logger;
use Carrier\Menu\ModuleRunner;
use Carrier\Menu\Next;
use Carrier\Session\Session;
use Carrier\Terminal\Disconnected;
use Tempest\Container\Singleton;

use function Tempest\EventBus\event;

/**
 * The door games: modules marked #[Door] plus external doors from DoorsConfig.
 */
#[Singleton]
final class DoorManager
{
    /** @var array<string, DoorDefinition> */
    private array $doors = [];

    /** @var array<string, int> active players per door */
    private array $players = [];

    public function __construct(
        private readonly ModuleRunner $modules,
        private readonly ExternalDoor $external,
        private readonly ArtPresenter $art,
        private readonly Logger $logger,
        DoorsConfig $config,
    ) {
        foreach ($config->doors as $door) {
            $this->register($door);
        }
    }

    public function register(DoorDefinition $door): void
    {
        $this->doors[$door->name] = $door;
        uasort($this->doors, static fn (DoorDefinition $a, DoorDefinition $b) => [$a->order, $a->title] <=> [$b->order, $b->title]);
    }

    /** @return array<string, DoorDefinition> */
    public function all(): array
    {
        return $this->doors;
    }

    /** @return array<string, DoorDefinition> doors this caller may enter */
    public function available(Session $session): array
    {
        return array_filter($this->doors, static fn (DoorDefinition $door) => $session->can($door->acs));
    }

    public function players(string $name): int
    {
        return $this->players[$name] ?? 0;
    }

    public function launch(string $name, Session $session): ?Next
    {
        $door = $this->doors[$name] ?? null;
        $terminal = $session->terminal;

        if ($door === null) {
            $terminal->writeln("\r\n|12That door is closed.|07")->pause();

            return null;
        }

        if (! $session->can($door->acs)) {
            $terminal->writeln("\r\n|12You don't have access to that door.|07")->pause();

            return null;
        }

        if ($door->maxNodes > 0 && $this->players($name) >= $door->maxNodes) {
            if ($this->art->show($session, 'doorbusy', ['pause' => true]) === null) {
                $terminal->writeln("\r\n|14All {$door->maxNodes} seats at {$door->title} are taken. |07Try again soon.")->pause();
            }

            return null;
        }

        if ($door->minMinutes > 0 && ($session->minutesLeft() ?? PHP_INT_MAX) < $door->minMinutes) {
            $terminal->writeln("\r\n|14You need {$door->minMinutes} minutes left to play.|07")->pause();

            return null;
        }

        $this->players[$name] = $this->players($name) + 1;
        $previous = $session->activity;
        $session->activity = 'Playing ' . $door->title;
        event(new DoorEntered($session, $name));

        try {
            if ($door->module !== null) {
                return $this->modules->run($door->module, $session, activity: $session->activity);
            }

            // An external program reads the raw connection: mouse reports would reach it as junk.
            $mouse = $session->terminal->mouseEnabled();
            $session->terminal->disableMouse();

            try {
                $this->external->run($door, $session);
            } finally {
                $mouse && $session->terminal->enableMouse();
            }

            return null;
        } catch (Disconnected $e) {
            throw $e;
        } catch (\Throwable $e) {
            $this->logger->error('Door {door} failed: {error}', ['door' => $name, 'error' => $e, 'exception' => $e]);
            $terminal->reset()->writeln("\r\n|12The door crashed. |07The sysop has been told.")->pause();

            return null;
        } finally {
            $this->players[$name]--;
            $session->activity = $previous;
            event(new DoorExited($session, $name));
        }
    }
}
