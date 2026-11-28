<?php

declare(strict_types=1);

namespace Carrier\Transport\Rlogin;

use Amp\ByteStream\StreamException;
use Amp\Socket\Socket;
use Amp\TimeoutCancellation;
use Carrier\Transport\BufferedConnection;
use Carrier\Transport\Credentials;

use function Amp\async;

final class RloginConnection extends BufferedConnection
{
    private bool $closed = false;

    private function __construct(private readonly Socket $socket, string $leftover, ?string $remoteAddress = null)
    {
        parent::__construct($remoteAddress ?? $socket->getRemoteAddress()->toString());
        $this->input->push($leftover);
        async($this->readLoop(...))->ignore();
    }

    /** @param string $buffer bytes already read from the socket (after a PROXY header) */
    public static function handshake(Socket $socket, ?string $remoteAddress = null, string $buffer = ''): self
    {
        $timeout = new TimeoutCancellation(10);

        while (substr_count($buffer, "\0") < 4) {
            $chunk = $socket->read($timeout);

            if ($chunk === null) {
                throw new \RuntimeException('rlogin client hung up during handshake');
            }

            $buffer .= $chunk;
        }

        $parts = explode("\0", $buffer, 5);
        [, $clientUser, $serverUser, $terminal] = $parts;
        $socket->write("\0");

        $connection = new self($socket, $parts[4] ?? '', $remoteAddress);
        $connection->info->type = strtolower(explode('/', $terminal)[0] ?: 'rlogin');

        if ($serverUser !== '') {
            $connection->credentials = new Credentials($serverUser, $clientUser !== '' ? $clientUser : null);
        }

        return $connection;
    }

    public function protocol(): string
    {
        return 'rlogin';
    }

    public function write(string $bytes): void
    {
        if ($this->closed) {
            return;
        }

        try {
            $this->socket->write($bytes);
        } catch (StreamException) {
            $this->close();
        }
    }

    public function close(): void
    {
        $this->closed = true;
        $this->input->close();
        $this->socket->close();
    }

    public function isClosed(): bool
    {
        return $this->closed || $this->socket->isClosed();
    }

    private function readLoop(): void
    {
        try {
            while (($chunk = $this->socket->read()) !== null) {
                $this->input->push($chunk);
                $this->input->waitForSpace(); // stop reading while the session is behind
            }
        } catch (StreamException) {
        } finally {
            $this->closed = true;
            $this->input->close();
        }
    }
}
