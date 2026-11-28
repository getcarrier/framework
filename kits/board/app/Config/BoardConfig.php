<?php

declare(strict_types=1);

namespace App\Config;

/** Settings for this board's own features (the framework's are in BbsConfig). */
final class BoardConfig
{
    /** @param list<string> $newUserQuestions real_name, location, email */
    public function __construct(
        public bool $newUsers = true,
        public string $handlePattern = '/^[A-Za-z0-9][A-Za-z0-9 _.\-]{1,23}$/',
        public array $reservedHandles = ['new', 'guest', 'bbs', 'sysop', 'all', 'system'],
        public array $newUserQuestions = ['real_name', 'location'],
        public int $minPasswordLength = 6,
        public int $oneliners = 10,
        public int $onelinerLength = 64,
        public int $lastCallers = 10,
    ) {
    }
}
