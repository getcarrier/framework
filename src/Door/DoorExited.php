<?php

declare(strict_types=1);

namespace Carrier\Door;

use Carrier\Session\Session;

final readonly class DoorExited
{
    public function __construct(public Session $session, public string $door)
    {
    }
}
