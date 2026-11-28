<?php

declare(strict_types=1);

namespace Carrier\Transport;

/**
 * A connection that carries control messages beside the screen, as JSON. The web terminal is one:
 * the board asks the page to download a file or open a file picker.
 */
interface ControlChannel
{
    /** @param array<string, mixed> $message must have a "type" */
    public function control(array $message): void;
}
