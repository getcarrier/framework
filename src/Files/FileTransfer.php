<?php

declare(strict_types=1);

namespace Carrier\Files;

use Amp\Process\Process;
use Carrier\Files\Storage\FileStore;
use Carrier\Log\Logger;
use Carrier\Session\Session;
use Carrier\Terminal\KeyCode;
use Carrier\Terminal\PipeCodes;
use Carrier\Terminal\Terminal;
use Carrier\Transport\ControlChannel;

use function Amp\ByteStream\buffer;

/**
 * Moves one file between the board and a caller. In the web terminal the page downloads the file
 * or opens a file picker; on telnet, SSH and rlogin the caller gets a link to open in a browser.
 * Both go through the web listener ({@see Transfers}).
 */
final readonly class FileTransfer
{
    public function __construct(
        private Transfers $transfers,
        private FilesConfig $config,
        private Logger $logger,
    ) {
    }

    public function available(): bool
    {
        return $this->transfers->available();
    }

    /**
     * Offer a file. Returns once the caller has the link (or the page has started the download);
     * $onServed runs when the file is actually fetched.
     *
     * @param (\Closure(): void)|null $onServed
     */
    public function send(Session $session, Terminal $terminal, FileStore $store, string $path, string $name, int $size, ?\Closure $onServed = null): bool
    {
        if (! $this->available()) {
            $terminal->writeln("\r\n|12Downloads need the board's web listener, and it is off.|07")->pause();

            return false;
        }

        $ticket = $this->transfers->offer($store, $path, $name, $size, $onServed);
        $label = '|15' . PipeCodes::escape($name) . ' |08(' . FileName::size($size) . ')|07';
        $connection = $session->connection;

        if ($connection instanceof ControlChannel) {
            $connection->control(['type' => 'download', 'url' => $this->transfers->downloadPath($ticket), 'name' => $name, 'size' => $size]);
            $terminal->writeln("\r\n|07Downloading {$label} in your browser.");
            $terminal->pause();

            return true;
        }

        $this->link($terminal, "Download {$label}", $this->transfers->baseUrl() . $this->transfers->downloadPath($ticket));

        return true;
    }

    /**
     * Ask the caller for a file and wait until it arrives, they press Escape, or the link expires.
     * The file has passed $rules and the scan command; the caller of this method stores it or
     * calls discard().
     */
    public function receive(Session $session, Terminal $terminal, UploadRules $rules): ?UploadedFile
    {
        if (! $this->available()) {
            $terminal->writeln("\r\n|12Uploads need the board's web listener, and it is off.|07")->pause();

            return null;
        }

        $ticket = $this->transfers->request($rules);
        $connection = $session->connection;
        $web = $connection instanceof ControlChannel;
        $types = $rules->extensions === [] ? 'any type' : implode(' ', array_map(static fn (string $x) => ".{$x}", $rules->extensions));

        if ($web) {
            $connection->control([
                'type' => 'upload',
                'url' => $this->transfers->uploadPath($ticket),
                'label' => $rules->label,
                'maxBytes' => $rules->maxBytes,
                'accept' => $rules->accept(),
            ]);
            $terminal->writeln("\r\n|07Choose a file in the panel that opened over the terminal.");
        } else {
            $this->link($terminal, 'Upload to |15' . PipeCodes::escape($rules->label) . '|07', $this->transfers->baseUrl() . $this->transfers->uploadPath($ticket), pause: false);
        }

        $terminal->writeln('|08Up to ' . FileName::size($rules->maxBytes) . ' · ' . PipeCodes::escape($types));
        $terminal->writeln('|08Waiting for the file. Press |07Esc|08 to cancel.|07');
        $shown = '';

        try {
            while (! $ticket->finished()) {
                if ($ticket->expired()) {
                    $terminal->writeln("\r\n|12The upload link expired.|07")->pause();

                    return null;
                }

                $key = $terminal->readKey(timeout: 0.25);

                if ($key !== null && ($key->is(KeyCode::Escape) || $key->isChar('Q'))) {
                    $terminal->writeln("\r\n|07Upload cancelled.");

                    return null;
                }

                $status = $ticket->expected !== null
                    ? sprintf('Receiving %s · %s of %s', $ticket->name, FileName::size($ticket->received), FileName::size($ticket->expected))
                    : '';

                if ($status !== $shown) {
                    $terminal->write("\r")->clearEol()->write('|03')->text($status)->write('|07');
                    $shown = $status;
                }
            }

            $terminal->write("\r")->clearEol();

            if ($ticket->state !== UploadState::Done || $ticket->file === null) {
                $terminal->writeln('|12' . PipeCodes::escape($ticket->error ?? 'The upload failed.') . '|07')->pause();

                return null;
            }

            $file = $ticket->file;
            $terminal->writeln('|07Received |15' . PipeCodes::escape($file->name) . ' |08(' . FileName::size($file->size) . ')|07');

            if (! $this->scan($terminal, $file)) {
                $file->discard();

                return null;
            }

            return $file;
        } finally {
            if ($ticket->state !== UploadState::Done) {
                $this->transfers->cancel($ticket);

                if ($web) {
                    $connection->control(['type' => 'transfer-cancel']);
                }
            }
        }
    }

    /** Run FilesConfig::$scanCommand on the file; false when it refuses the file. */
    private function scan(Terminal $terminal, UploadedFile $file): bool
    {
        if ($this->config->scanCommand === []) {
            return true;
        }

        $terminal->writeln('|08Scanning…|07');
        $command = array_map(static fn (string $part) => str_replace('{file}', $file->path, $part), $this->config->scanCommand);

        try {
            $process = Process::start($command);
            $output = buffer($process->getStdout());
            $code = $process->join();
        } catch (\Throwable $e) {
            $this->logger->error('upload scan could not run: {error}', ['error' => $e->getMessage()]);
            $terminal->writeln('|12The virus scanner could not run, so the file was refused.|07')->pause();

            return false;
        }

        if ($code !== 0) {
            $this->logger->warning('upload scan refused {name}: {output}', ['name' => $file->name, 'output' => trim($output)]);
            $terminal->writeln('|12The virus scanner refused the file.|07')->pause();

            return false;
        }

        return true;
    }

    private function link(Terminal $terminal, string $title, string $url, bool $pause = true): void
    {
        $minutes = $this->config->linkMinutes;
        $terminal->writeln("\r\n|07{$title}")->writeln("|08Open this link in a browser within {$minutes} minutes:|07")->writeln();
        $terminal->write('  |11');

        // Terminals that understand OSC 8 make the link clickable; others show the plain URL.
        if (self::hyperlinks($terminal)) {
            $terminal->raw("\e]8;;{$url}\e\\")->text($url)->raw("\e]8;;\e\\");
        } else {
            $terminal->text($url);
        }

        $terminal->writeln('|07')->writeln();

        if ($pause) {
            $terminal->pause();
        }
    }

    private static function hyperlinks(Terminal $terminal): bool
    {
        return (bool) preg_match('/xterm|kitty|wezterm|alacritty|iterm|foot|ghostty|vte|tmux|screen/i', $terminal->info->type)
            && ! preg_match('/syncterm|netrunner|ansi-bbs|cterm/i', $terminal->info->type);
    }
}
