<?php

declare(strict_types=1);

namespace Carrier\Door;

/**
 * A door the board offers: a native module, or an external program over stdio.
 */
final readonly class DoorDefinition
{
    /**
     * @param class-string|null    $module   native door module
     * @param list<string>|null    $command  external program; placeholders: {node} {dropFile} {dropFileDir}
     *                                       {userId} {handle} {termWidth} {termHeight} {timeLeft} {encoding}
     * @param string               $dropFile door, door32, dorinfo or chain
     * @param string               $encoding what the door speaks: cp437 or utf8
     * @param array<string, string> $env
     */
    public function __construct(
        public string $name,
        public string $title,
        public string $description = '',
        public ?string $acs = null,
        public int $maxNodes = 0,
        public int $minMinutes = 0,
        public ?string $module = null,
        public ?array $command = null,
        public ?string $cwd = null,
        public string $dropFile = 'door32',
        public int $commType = 0,
        public string $encoding = 'cp437',
        public array $env = [],
        public int $timeout = 0,
        public int $order = 0,
    ) {
    }

    public static function fromAttribute(Door $door, string $module): self
    {
        return new self(
            name: $door->name,
            title: $door->title,
            description: $door->description,
            acs: $door->acs,
            maxNodes: $door->maxNodes,
            minMinutes: $door->minMinutes,
            module: $module,
            order: $door->order,
        );
    }

    public function isExternal(): bool
    {
        return $this->command !== null;
    }
}
