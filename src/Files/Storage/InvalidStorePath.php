<?php

declare(strict_types=1);

namespace Carrier\Files\Storage;

final class InvalidStorePath extends \InvalidArgumentException
{
    public function __construct(string $path)
    {
        parent::__construct(sprintf('Invalid store path "%s"', addcslashes($path, "\0..\37")));
    }
}
