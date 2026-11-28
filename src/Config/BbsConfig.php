<?php

declare(strict_types=1);

namespace Carrier\Config;

use Carrier\Session\Middleware\BlockAddresses;
use Carrier\Session\Middleware\DetectTerminal;

use function Tempest\root_path;

/**
 * The board itself. Override it with a bbs.config.php anywhere in the application:
 *
 *   return new BbsConfig(name: 'The Neon Basement', sysop: 'Phosphor', nodes: 8);
 */
final class BbsConfig
{
    /**
     * @param list<class-string> $pipeline        steps every connection passes before the start menu:
     *                                            handle(Session $session, Closure $next)
     * @param list<string>       $blockedAddresses exact IPs, prefix* or CIDR ranges
     * @param array<int, SecurityLevel> $levels    minimum security level => level
     */
    public function __construct(
        public string $name = 'Carrier BBS',
        public string $sysop = 'Sysop',
        public string $location = '',
        public string $tagline = '',
        public string $hostname = 'localhost',
        public int $nodes = 16,
        public string $startMenu = 'matrix',
        public string $mainMenu = 'main',
        public array $pipeline = [BlockAddresses::class, DetectTerminal::class],
        public array $blockedAddresses = [],
        public string $theme = 'default',
        public string $menuStyle = 'lightbar',
        public int $idleTimeout = 600,
        public bool $requireAnsi = false,
        public int $newUserLevel = 20,
        public int $sysopLevel = 255,
        public array $levels = [
            0 => new SecurityLevel('Locked out', 5),
            10 => new SecurityLevel('Guest', 30),
            20 => new SecurityLevel('Caller', 90),
            100 => new SecurityLevel('Elite', 0),
            255 => new SecurityLevel('Sysop', 0),
        ],
        public string $dateFormat = 'Y-m-d',
        public string $timeFormat = 'H:i',
        public ?string $storagePath = null,
        public ?string $resourcePath = null,
    ) {
        $this->storagePath ??= root_path('storage');
        $this->resourcePath ??= root_path('resources');
    }

    public function level(int $securityLevel): SecurityLevel
    {
        $levels = $this->levels;
        krsort($levels);

        foreach ($levels as $minimum => $level) {
            if ($securityLevel >= $minimum) {
                return $level;
            }
        }

        return new SecurityLevel('User', 60);
    }

    public function storage(string $path = ''): string
    {
        return rtrim((string) $this->storagePath, '/') . ($path === '' ? '' : '/' . ltrim($path, '/'));
    }

    public function resources(string $path = ''): string
    {
        return rtrim((string) $this->resourcePath, '/') . ($path === '' ? '' : '/' . ltrim($path, '/'));
    }
}
