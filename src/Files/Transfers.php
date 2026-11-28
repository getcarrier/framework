<?php

declare(strict_types=1);

namespace Carrier\Files;

use Amp\Http\HttpStatus;
use Amp\Http\Server\Request;
use Amp\Http\Server\Response;
use Carrier\Config\BbsConfig;
use Carrier\Files\Storage\FileStore;
use Carrier\Files\Storage\StoreException;
use Carrier\Log\Logger;
use Tempest\Container\Singleton;

/**
 * Download and upload links. A module asks for one (through FileTransfer), the caller's browser
 * follows it to the web listener, and these handlers serve or receive the file. Links are random
 * tokens that expire after FilesConfig::$linkMinutes; nothing else gives access to a file.
 */
#[Singleton]
final class Transfers
{
    /** @var array<string, DownloadTicket> */
    private array $downloads = [];

    /** @var array<string, UploadTicket> */
    private array $uploads = [];

    /** The web listener's address, set when it starts; null while it is off. */
    private ?string $listening = null;

    public function __construct(
        private readonly FilesConfig $config,
        private readonly BbsConfig $bbs,
        private readonly Logger $logger,
    ) {
    }

    public function listenOn(?string $address): void
    {
        $this->listening = $address;
    }

    /** Whether callers can move files at all: that needs the web listener. */
    public function available(): bool
    {
        return $this->listening !== null;
    }

    /** The web listener as a browser reaches it, without a trailing slash. */
    public function baseUrl(): string
    {
        if ($this->config->publicUrl !== null) {
            return rtrim($this->config->publicUrl, '/');
        }

        $port = substr((string) strrchr((string) $this->listening, ':'), 1) ?: '8080';

        return "http://{$this->bbs->hostname}" . ($port === '80' ? '' : ":{$port}");
    }

    /** @param (\Closure(): void)|null $onServed */
    public function offer(FileStore $store, string $path, string $name, int $size, ?\Closure $onServed = null): DownloadTicket
    {
        $this->prune();
        $ticket = new DownloadTicket(self::token(), $store, $path, $name, $size, $this->expiry(), $onServed);

        return $this->downloads[$ticket->token] = $ticket;
    }

    public function request(UploadRules $rules): UploadTicket
    {
        $this->prune();
        $ticket = new UploadTicket(self::token(), $rules, $this->expiry());

        return $this->uploads[$ticket->token] = $ticket;
    }

    /** Stop waiting for an upload: an upload in progress is refused when its next chunk arrives. */
    public function cancel(UploadTicket $ticket): void
    {
        if (! $ticket->finished()) {
            $ticket->state = UploadState::Cancelled;
        }

        $ticket->file?->discard();
        unset($this->uploads[$ticket->token]);
    }

    public function downloadPath(DownloadTicket $ticket): string
    {
        return '/files/d/' . $ticket->token;
    }

    public function uploadPath(UploadTicket $ticket): string
    {
        return '/files/u/' . $ticket->token;
    }

    // ------------------------------------------------------------------ HTTP

    public function download(string $token): Response
    {
        $ticket = $this->downloads[$token] ?? null;

        if ($ticket === null || $ticket->expired()) {
            return self::text(HttpStatus::NOT_FOUND, 'This download link has expired. Ask the board for a new one.');
        }

        try {
            $url = $ticket->store->temporaryUrl($ticket->path, $ticket->name, 300);
            $response = $url !== null
                ? new Response(HttpStatus::FOUND, ['location' => $url, 'cache-control' => 'no-store'])
                : new Response(HttpStatus::OK, [
                    'content-type' => 'application/octet-stream',
                    'content-length' => (string) $ticket->size,
                    'content-disposition' => self::disposition($ticket->name),
                    'cache-control' => 'no-store',
                    'x-content-type-options' => 'nosniff',
                ], $ticket->store->read($ticket->path));
        } catch (StoreException $e) {
            $this->logger->error('download {name} failed: {error}', ['name' => $ticket->name, 'error' => $e->getMessage()]);

            return self::text(HttpStatus::SERVICE_UNAVAILABLE, 'The file could not be read. Try again later.');
        }

        if (! $ticket->served) {
            $ticket->served = true;

            try {
                ($ticket->onServed)?->__invoke();
            } catch (\Throwable $e) {
                $this->logger->error('recording download of {name} failed: {error}', ['name' => $ticket->name, 'error' => $e, 'exception' => $e]);
            }
        }

        return $response;
    }

    public function uploadPage(string $token): Response
    {
        $ticket = $this->uploads[$token] ?? null;

        if ($ticket === null || $ticket->expired() || $ticket->state !== UploadState::Waiting) {
            return self::text(HttpStatus::NOT_FOUND, 'This upload link has expired or was already used. Ask the board for a new one.');
        }

        return new Response(HttpStatus::OK, [
            'content-type' => 'text/html; charset=utf-8',
            'cache-control' => 'no-store',
            'x-frame-options' => 'DENY',
        ], UploadPage::render($this->bbs->name, $ticket->rules, $this->uploadPath($ticket)));
    }

    public function upload(Request $request, string $token): Response
    {
        $ticket = $this->uploads[$token] ?? null;

        if ($ticket === null || $ticket->expired()) {
            return self::json(HttpStatus::NOT_FOUND, 'This upload link has expired. Ask the board for a new one.');
        }

        if ($ticket->state !== UploadState::Waiting) {
            return self::json(HttpStatus::CONFLICT, 'This upload link was already used.');
        }

        $name = FileName::sanitize((string) ($request->getQueryParameter('name') ?? ''));
        $length = $request->getHeader('content-length');
        $rules = $ticket->rules;

        $refusal = match (true) {
            $name === null => [HttpStatus::BAD_REQUEST, 'The file needs a name.'],
            ! $rules->allows($name) => [HttpStatus::UNSUPPORTED_MEDIA_TYPE, sprintf('.%s files are not accepted here.', FileName::extension($name) ?: '(none)')],
            $length === null || ! ctype_digit($length) => [HttpStatus::LENGTH_REQUIRED, 'The upload has no size.'],
            (int) $length > $rules->maxBytes => [HttpStatus::PAYLOAD_TOO_LARGE, 'The file is larger than ' . FileName::size($rules->maxBytes) . '.'],
            (int) $length === 0 => [HttpStatus::BAD_REQUEST, 'The file is empty.'],
            default => null,
        };

        if ($refusal !== null) {
            $ticket->state = UploadState::Failed;
            $ticket->error = $refusal[1];

            return self::json($refusal[0], $refusal[1]);
        }

        $ticket->state = UploadState::Receiving;
        $ticket->name = $name;
        $ticket->expected = (int) $length;
        $temp = (string) tempnam(sys_get_temp_dir(), 'carrier-upload-');
        $out = fopen($temp, 'wb');
        $hash = hash_init('sha256');
        $body = $request->getBody();
        $body->increaseSizeLimit($rules->maxBytes + 1);

        try {
            while (($chunk = $body->read()) !== null) {
                if ($ticket->state === UploadState::Cancelled) {
                    throw new \RuntimeException('The upload was cancelled on the board.');
                }

                $ticket->received += strlen($chunk);

                if ($ticket->received > $rules->maxBytes) {
                    throw new \RuntimeException('The file is larger than ' . FileName::size($rules->maxBytes) . '.');
                }

                fwrite($out, $chunk);
                hash_update($hash, $chunk);
            }

            if ($ticket->received !== $ticket->expected) {
                throw new \RuntimeException('The upload stopped before the whole file arrived.');
            }
        } catch (\Throwable $e) {
            fclose($out);
            @unlink($temp);
            $cancelled = $ticket->state === UploadState::Cancelled;
            $ticket->state = $cancelled ? UploadState::Cancelled : UploadState::Failed;
            $ticket->error = $e instanceof \RuntimeException ? $e->getMessage() : 'The upload failed.';

            return self::json($cancelled ? HttpStatus::GONE : HttpStatus::BAD_REQUEST, $ticket->error);
        }

        fclose($out);
        $mime = class_exists(\finfo::class) ? ((new \finfo(FILEINFO_MIME_TYPE))->file($temp) ?: 'application/octet-stream') : 'application/octet-stream';
        $ticket->file = new UploadedFile($name, $temp, $ticket->received, hash_final($hash), $mime);
        $ticket->state = UploadState::Done;
        unset($this->uploads[$ticket->token]);

        return self::json(HttpStatus::OK, 'Received. Go back to the board to finish.', ok: true);
    }

    // --------------------------------------------------------------- helpers

    private function expiry(): float
    {
        return microtime(true) + max(1, $this->config->linkMinutes) * 60;
    }

    private function prune(): void
    {
        $now = microtime(true);
        $this->downloads = array_filter($this->downloads, static fn (DownloadTicket $t) => $t->expiresAt > $now);

        foreach ($this->uploads as $token => $ticket) {
            if ($ticket->expired() || ($ticket->finished() && $ticket->expiresAt < $now)) {
                $ticket->file?->discard();
                unset($this->uploads[$token]);
            }
        }
    }

    private static function token(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '=');
    }

    private static function disposition(string $name): string
    {
        $ascii = addcslashes((string) preg_replace('/[^\x20-\x7E]/', '_', $name), '"\\');

        return "attachment; filename=\"{$ascii}\"; filename*=UTF-8''" . rawurlencode($name);
    }

    private static function text(int $status, string $message): Response
    {
        return new Response($status, ['content-type' => 'text/plain; charset=utf-8', 'cache-control' => 'no-store'], $message . "\n");
    }

    private static function json(int $status, string $message, bool $ok = false): Response
    {
        return new Response($status, ['content-type' => 'application/json', 'cache-control' => 'no-store'], json_encode(
            ['ok' => $ok, 'message' => $message],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        ));
    }
}
