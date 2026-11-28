<?php

declare(strict_types=1);

namespace Carrier\Transport;

final readonly class Credentials
{
    public function __construct(
        public string $username,
        #[\SensitiveParameter] public ?string $password = null,
        /** The transport already verified these against the user database. */
        public bool $verified = false,
    ) {
    }
}
