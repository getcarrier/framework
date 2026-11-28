<?php

declare(strict_types=1);

namespace Carrier\Transport;

use Amp\Cancellation;
use Carrier\Terminal\TerminalInfo;

/**
 * A caller's byte pipe, whatever carries it (telnet, SSH, websocket, rlogin).
 */
interface Connection
{
    /** Next chunk of input, or null once the caller has hung up. */
    public function read(?Cancellation $cancellation = null): ?string;

    public function write(string $bytes): void;

    public function close(): void;

    public function isClosed(): bool;

    public function remoteAddress(): string;

    /** 'telnet', 'ssh', 'web', 'rlogin'. */
    public function protocol(): string;

    /** Whether the link is encrypted end to end (SSH, wss). */
    public function isSecure(): bool;

    public function info(): TerminalInfo;

    /** Credentials the transport collected before the session began (SSH, rlogin), if any. */
    public function credentials(): ?Credentials;
}
