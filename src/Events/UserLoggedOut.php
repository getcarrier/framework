<?php

declare(strict_types=1);

namespace Carrier\Events;

use Carrier\Session\Session;

final readonly class UserLoggedOut
{
    public function __construct(public Session $session)
    {
    }
}
