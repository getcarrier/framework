<?php

declare(strict_types=1);

namespace Carrier\Door;

use Carrier\Session\Session;

final readonly class DoorEntered
{
    public function __construct(public Session $session, public string $door)
    {
    }
}
