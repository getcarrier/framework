<?php

declare(strict_types=1);

namespace Carrier\Transport;

use Amp\Cancellation;
use Carrier\Terminal\TerminalInfo;

/**
 * Base for transports whose reader loop pushes decoded input into an {@see InputBuffer}.
 */
abstract class BufferedConnection implements Connection
{
    protected readonly InputBuffer $input;

    protected readonly TerminalInfo $info;

    protected ?Credentials $credentials = null;

    public function __construct(protected readonly string $remoteAddress)
    {
        $this->input = new InputBuffer();
        $this->info = new TerminalInfo();
    }

    public function read(?Cancellation $cancellation = null): ?string
    {
        return $this->input->read($cancellation);
    }

    public function remoteAddress(): string
    {
        return $this->remoteAddress;
    }

    public function info(): TerminalInfo
    {
        return $this->info;
    }

    public function credentials(): ?Credentials
    {
        return $this->credentials;
    }

    public function isSecure(): bool
    {
        return false;
    }
}
