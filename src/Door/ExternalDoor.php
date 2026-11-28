<?php

declare(strict_types=1);

namespace Carrier\Door;

use Amp\ByteStream\StreamException;
use Amp\CancelledException;
use Amp\DeferredCancellation;
use Amp\Process\Process;
use Amp\TimeoutCancellation;
use Carrier\Door\DropFile\DropFileWriter;
use Carrier\Log\Logger;
use Carrier\Session\Session;
use Carrier\Terminal\Cp437;
use Carrier\Terminal\Encoding;

use function Amp\async;

/**
 * Runs an external door program with its stdin/stdout wired to the caller ("stdio" doors,
 * like ENiGMA½'s abracadabra). DOS doors run the same way under DOSEMU with a virtual COM port.
 *
 * See {@see DoorDefinition} for the options.
 */
final readonly class ExternalDoor
{
    public function __construct(
        private DropFileWriter $dropFiles,
        private Logger $logger,
    ) {
    }

    public function run(DoorDefinition $door, Session $session): int
    {
        $name = $door->name;
        $terminal = $session->terminal;
        $dir = $session->config->storage("doors/node{$session->node}");
        is_dir($dir) || mkdir($dir, 0o775, true);

        $dropFile = $this->dropFiles->write($door->dropFile, $session, $dir, $door->commType);
        $vars = [
            '{node}' => (string) $session->node,
            '{dropFile}' => $dropFile,
            '{dropFileDir}' => $dir,
            '{userId}' => (string) $session->user()->key(),
            '{handle}' => $session->user()->handle,
            '{termWidth}' => (string) $terminal->info->cols,
            '{termHeight}' => (string) $terminal->info->rows,
            '{timeLeft}' => (string) ($session->minutesLeft() ?? 546),
            '{encoding}' => $terminal->info->encoding->value,
        ];

        $command = array_map(static fn (string $part) => strtr($part, $vars), $door->command ?? throw new \InvalidArgumentException("Door [{$name}] has no command"));
        $env = [
            ...getenv(),
            'TERM' => $terminal->info->ansi ? 'ansi' : 'dumb',
            'COLUMNS' => (string) $terminal->info->cols,
            'LINES' => (string) $terminal->info->rows,
            'CARRIER_NODE' => (string) $session->node,
            'CARRIER_DROPFILE' => $dropFile,
            'CARRIER_ENCODING' => $terminal->info->encoding->value,
            ...$door->env,
        ];

        $this->logger->info('Node {node}: {handle} enters door {door}', ['node' => $session->node, 'handle' => $session->handle(), 'door' => $name]);

        $process = Process::start($command, $door->cwd, $env);
        $doorCp437 = strtolower($door->encoding) === 'cp437';
        $termCp437 = $terminal->info->encoding === Encoding::Cp437;
        $finished = new DeferredCancellation();

        $output = async(function () use ($process, $terminal, $doorCp437, $termCp437): void {
            $carry = '';

            while (($chunk = $process->getStdout()->read()) !== null) {
                if ($doorCp437 === $termCp437) {
                    $terminal->bytes($chunk);
                    continue;
                }

                if ($doorCp437) {
                    $terminal->bytes(Cp437::decode($chunk));
                    continue;
                }

                // UTF-8 door on a CP437 terminal: never split a character between chunks.
                $chunk = $carry . $chunk;
                $cut = $this->completeUtf8Length($chunk);
                $carry = substr($chunk, $cut);
                $terminal->bytes(Cp437::encode(substr($chunk, 0, $cut)));
            }
        });

        $errors = async(function () use ($process, $name): void {
            while (($chunk = $process->getStderr()->read()) !== null) {
                $this->logger->warning('Door {door}: {stderr}', ['door' => $name, 'stderr' => trim($chunk)]);
            }
        });

        $input = async(function () use ($session, $process, $finished, $doorCp437, $termCp437): void {
            $lastWasCr = false;

            try {
                while (($data = $session->connection->read($finished->getCancellation())) !== null) {
                    // Enter arrives as CR LF or CR NUL from telnet clients; doors want a bare CR.
                    $clean = '';

                    foreach (str_split($data) as $byte) {
                        if ($lastWasCr && ($byte === "\n" || $byte === "\0")) {
                            $lastWasCr = false;
                            continue;
                        }

                        $lastWasCr = $byte === "\r";
                        $clean .= $byte;
                    }

                    if ($doorCp437 && ! $termCp437) {
                        $clean = Cp437::encode($clean);
                    } elseif (! $doorCp437 && $termCp437) {
                        $clean = Cp437::decode($clean);
                    }

                    $process->getStdin()->write($clean);
                }

                $process->kill(); // caller hung up
            } catch (CancelledException|StreamException) {
                // door ended first
            }
        });

        $timeout = $door->timeout ?: (($session->minutesLeft() ?? 0) * 60);

        try {
            $code = $process->join($timeout > 0 ? new TimeoutCancellation($timeout) : null);
        } catch (CancelledException) {
            $process->kill();
            $code = -1;
        }

        $finished->cancel();
        $output->await();
        $errors->await();
        $input->await();

        $terminal->reset()->showCursor()->raw("\e[r");
        $this->logger->info('Node {node}: door {door} exited with {code}', ['node' => $session->node, 'door' => $name, 'code' => $code]);

        return $code;
    }

    private function completeUtf8Length(string $bytes): int
    {
        $length = strlen($bytes);

        for ($back = 1; $back <= min(3, $length); $back++) {
            $ord = ord($bytes[$length - $back]);

            if (($ord & 0xC0) === 0x80) {
                continue; // continuation byte
            }

            $need = match (true) {
                ($ord & 0xE0) === 0xC0 => 2,
                ($ord & 0xF0) === 0xE0 => 3,
                ($ord & 0xF8) === 0xF0 => 4,
                default => 1,
            };

            return $need > $back ? $length - $back : $length;
        }

        return $length;
    }
}
