<?php

declare(strict_types=1);

namespace Carrier\Transport\Telnet;

use Amp\ByteStream\StreamException;
use Amp\DeferredFuture;
use Amp\Socket\Socket;
use Amp\TimeoutCancellation;
use Carrier\Transport\BufferedConnection;

use function Amp\async;

final class TelnetConnection extends BufferedConnection
{
    /** Options we perform (server side). */
    private const array LOCAL = [Telnet::ECHO, Telnet::SGA, Telnet::BINARY];

    /** Options we want the client to perform. */
    private const array REMOTE = [Telnet::NAWS, Telnet::TTYPE, Telnet::SGA, Telnet::BINARY, Telnet::NEW_ENVIRON];

    private readonly TelnetParser $parser;

    /** @var array<int, bool> */
    private array $localEnabled = [];

    /** @var array<int, bool> */
    private array $remoteEnabled = [];

    /** @var array<int, bool> options we asked for, so their acknowledgement is not answered again */
    private array $requested = [];

    private bool $closed = false;

    private ?DeferredFuture $negotiated = null;

    private bool $gotSize = false;

    private bool $gotType = false;

    /** @param string $leftover bytes already read from the socket (after a PROXY header) */
    public function __construct(
        private readonly Socket $socket,
        ?string $remoteAddress = null,
        private string $leftover = '',
    ) {
        parent::__construct($remoteAddress ?? $socket->getRemoteAddress()->toString());
        $this->parser = new TelnetParser();
        $this->info->type = 'telnet';
    }

    public function protocol(): string
    {
        return 'telnet';
    }

    /**
     * Start reading, offer our options and give the client a moment to answer.
     * Clients that never speak telnet (raw TCP, nc) are served as plain sockets.
     */
    public function open(float $wait = 1.0): void
    {
        async($this->readLoop(...))->ignore();

        $this->negotiated = new DeferredFuture();
        $this->socket->write(
            Telnet::command(Telnet::WILL, Telnet::ECHO)
            . Telnet::command(Telnet::WILL, Telnet::SGA)
            . Telnet::command(Telnet::DO, Telnet::SGA)
            . Telnet::command(Telnet::WILL, Telnet::BINARY)
            . Telnet::command(Telnet::DO, Telnet::BINARY)
            . Telnet::command(Telnet::DO, Telnet::TTYPE)
            . Telnet::command(Telnet::DO, Telnet::NAWS),
        );

        foreach ([Telnet::ECHO, Telnet::SGA, Telnet::BINARY, Telnet::TTYPE, Telnet::NAWS] as $option) {
            $this->requested[$option] = true;
        }

        try {
            $this->negotiated->getFuture()->await(new TimeoutCancellation($wait));
        } catch (\Amp\CancelledException) {
            // Whatever we have by now is what we get.
        }

        $this->negotiated = null;

        if (! $this->parser->sawTelnet) {
            $this->info->type = 'raw';
        }
    }

    public function write(string $bytes): void
    {
        if ($this->closed) {
            return;
        }

        try {
            $this->socket->write($this->parser->sawTelnet ? Telnet::escape($bytes) : $bytes);
        } catch (StreamException) {
            $this->closed = true;
            $this->input->close();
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
            $chunk = $this->leftover !== '' ? $this->leftover : $this->socket->read();
            $this->leftover = '';

            for (; $chunk !== null; $chunk = $this->socket->read()) {
                $parsed = $this->parser->feed($chunk);

                foreach ($parsed['commands'] as [$command, $option]) {
                    $this->negotiate($command, $option);
                }

                foreach ($parsed['subnegotiations'] as [$option, $payload]) {
                    $this->subnegotiation($option, $payload);
                }

                $this->input->push($parsed['data']);
                $this->input->waitForSpace(); // stop reading while the session is behind
            }
        } catch (StreamException) {
            // treated as hang-up below
        } finally {
            $this->closed = true;
            $this->input->close();
        }
    }

    private function negotiate(int $command, int $option): void
    {
        $reply = match ($command) {
            Telnet::WILL => $this->onWill($option),
            Telnet::WONT => $this->onWont($option),
            Telnet::DO => $this->onDo($option),
            Telnet::DONT => $this->onDont($option),
            default => '',
        };

        if ($reply !== '') {
            $this->socket->write($reply);
        }
    }

    private function onWill(int $option): string
    {
        if (! in_array($option, self::REMOTE, true)) {
            return Telnet::command(Telnet::DONT, $option);
        }

        if ($this->remoteEnabled[$option] ?? false) {
            return '';
        }

        $this->remoteEnabled[$option] = true;
        $reply = ($this->requested[$option] ?? false) ? '' : Telnet::command(Telnet::DO, $option);

        return $reply . match ($option) {
            Telnet::TTYPE => Telnet::subnegotiation(Telnet::TTYPE, chr(Telnet::TTYPE_SEND)),
            default => '',
        };
    }

    private function onWont(int $option): string
    {
        $was = $this->remoteEnabled[$option] ?? false;
        $this->remoteEnabled[$option] = false;

        if ($option === Telnet::TTYPE) {
            $this->gotType = true;
            $this->checkNegotiated();
        }

        if ($option === Telnet::NAWS) {
            $this->gotSize = true;
            $this->checkNegotiated();
        }

        return $was ? Telnet::command(Telnet::DONT, $option) : '';
    }

    private function onDo(int $option): string
    {
        if (! in_array($option, self::LOCAL, true)) {
            return Telnet::command(Telnet::WONT, $option);
        }

        if ($this->localEnabled[$option] ?? false) {
            return '';
        }

        $this->localEnabled[$option] = true;

        return ($this->requested[$option] ?? false) ? '' : Telnet::command(Telnet::WILL, $option);
    }

    private function onDont(int $option): string
    {
        $was = $this->localEnabled[$option] ?? false;
        $this->localEnabled[$option] = false;

        return $was ? Telnet::command(Telnet::WONT, $option) : '';
    }

    private function subnegotiation(int $option, string $payload): void
    {
        if ($option === Telnet::NAWS && strlen($payload) >= 4) {
            ['w' => $w, 'h' => $h] = unpack('nw/nh', $payload);
            $this->info->resize($w ?: 80, $h ?: 24);
            $this->gotSize = true;
        }

        if ($option === Telnet::TTYPE && $payload !== '' && ord($payload[0]) === Telnet::TTYPE_IS) {
            $this->info->type = strtolower(trim(substr($payload, 1)));
            $this->gotType = true;
        }

        $this->checkNegotiated();
    }

    private function checkNegotiated(): void
    {
        if ($this->gotSize && $this->gotType && $this->negotiated !== null && ! $this->negotiated->isComplete()) {
            $this->negotiated->complete();
        }
    }
}
