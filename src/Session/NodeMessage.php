<?php

declare(strict_types=1);

namespace Carrier\Session;

/** A message delivered to a node: a page from another caller, a sysop broadcast, a system notice. */
final readonly class NodeMessage
{
    public const string PAGE = 'page';

    public const string BROADCAST = 'broadcast';

    public const string SYSTEM = 'system';

    public float $at;

    public function __construct(
        public string $text,
        public string $from = 'System',
        public ?int $fromNode = null,
        public string $kind = self::SYSTEM,
    ) {
        $this->at = microtime(true);
    }
}
