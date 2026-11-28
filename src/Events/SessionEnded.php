<?php

declare(strict_types=1);

namespace Carrier\Events;

use Carrier\Session\Session;

final readonly class SessionEnded
{
    public function __construct(public Session $session)
    {
    }
}
