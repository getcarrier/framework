<?php

declare(strict_types=1);

namespace Carrier\Files\Storage;

use Amp\ByteStream\ReadableResourceStream;
use Amp\ByteStream\ReadableStream;
use Amp\Http\Client\HttpClient;
use Amp\Http\Client\HttpClientBuilder;
use Amp\Http\Client\Request;
use Amp\Http\Client\Response;
use Amp\Http\Client\StreamedContent;

/**
 * Files in an S3 bucket, or any S3-compatible service (Cloudflare R2, MinIO, Backblaze B2,
 * DigitalOcean Spaces) through $endpoint. Requests go through Amp's HTTP client, so a transfer
 * never stalls the other callers. Browsers download straight from the bucket with presigned URLs.
 */
final class S3Store implements FileStore
{
    private readonly SigV4 $signer;

    private readonly HttpClient $http;

    /**
     * @param string|null $endpoint e.g. "https://<account>.r2.cloudflarestorage.com" or "http://127.0.0.1:9000";
     *                              null means AWS ("https://<bucket>.s3.<region>.amazonaws.com")
     * @param bool|null $pathStyle "<endpoint>/<bucket>/<key>" instead of "<bucket>.<host>/<key>";
     *                             defaults to on with a custom endpoint, off for AWS
     * @param string $prefix folder inside the bucket that every path is relative to
     */
    public function __construct(
        public readonly string $bucket,
        public readonly string $region,
        string $accessKey,
        #[\SensitiveParameter] string $secretKey,
        public readonly ?string $endpoint = null,
        public readonly string $prefix = '',
        private ?bool $pathStyle = null,
        ?HttpClient $http = null,
    ) {
        $this->signer = new SigV4($accessKey, $secretKey, $region);
        $this->http = $http ?? HttpClientBuilder::buildDefault();
        $this->pathStyle ??= $endpoint !== null;
    }

    public function exists(string $path): bool
    {
        return $this->size($path) !== null;
    }

    public function size(string $path): ?int
    {
        $response = $this->send('HEAD', $path);
        $response->getBody()->buffer();

        return match ($response->getStatus()) {
            200 => (int) $response->getHeader('content-length'),
            404 => null,
            default => throw $this->failure('HEAD', $path, $response),
        };
    }

    public function put(string $path, string $localFile): void
    {
        $handle = @fopen($localFile, 'rb');

        if ($handle === false) {
            throw new StoreException("Cannot open {$localFile}");
        }

        $body = StreamedContent::fromStream(new ReadableResourceStream($handle, 65_536), (int) filesize($localFile), 'application/octet-stream');
        $response = $this->send('PUT', $path, $body, (string) hash_file('sha256', $localFile));
        $text = $response->getBody()->buffer();

        if ($response->getStatus() !== 200) {
            throw $this->failure('PUT', $path, $response, $text);
        }
    }

    public function read(string $path): ReadableStream
    {
        $response = $this->send('GET', $path);

        if ($response->getStatus() !== 200) {
            throw $this->failure('GET', $path, $response, $response->getBody()->buffer());
        }

        return $response->getBody();
    }

    public function delete(string $path): void
    {
        $response = $this->send('DELETE', $path);
        $text = $response->getBody()->buffer();

        if (! in_array($response->getStatus(), [200, 204, 404], true)) {
            throw $this->failure('DELETE', $path, $response, $text);
        }
    }

    public function temporaryUrl(string $path, string $downloadName, int $seconds): ?string
    {
        [$base, $host, $uri] = $this->location($path);
        $disposition = 'attachment; filename="' . addcslashes(preg_replace('/[^\x20-\x7E]/', '_', $downloadName) ?? '', '"\\')
            . '"; filename*=UTF-8\'\'' . rawurlencode($downloadName);

        return $base . $uri . '?' . $this->signer->presign($host, $uri, max(1, min($seconds, 604_800)), [
            'response-content-disposition' => $disposition,
        ]);
    }

    /** @return array{string, string, string} scheme://host, host, encoded path */
    private function location(string $path): array
    {
        $key = StorePath::normalize($this->prefix !== '' ? $this->prefix . '/' . $path : $path);

        if ($this->endpoint === null) {
            $host = $this->pathStyle ? "s3.{$this->region}.amazonaws.com" : "{$this->bucket}.s3.{$this->region}.amazonaws.com";
            $scheme = 'https';
        } else {
            $parts = parse_url($this->endpoint);
            $scheme = $parts['scheme'] ?? 'https';
            $host = ($parts['host'] ?? '') . (isset($parts['port']) ? ':' . $parts['port'] : '');
            $host = $this->pathStyle ? $host : "{$this->bucket}.{$host}";
        }

        $uri = '/' . ($this->pathStyle ? rawurlencode($this->bucket) . '/' : '') . SigV4::encodePath($key);

        return ["{$scheme}://{$host}", $host, $uri];
    }

    private function send(string $method, string $path, ?StreamedContent $body = null, string $payloadHash = SigV4::UNSIGNED): Response
    {
        [$base, $host, $uri] = $this->location($path);
        $payloadHash = $body === null ? hash('sha256', '') : $payloadHash;
        $request = new Request($base . $uri, $method);

        foreach ($this->signer->sign($method, $uri, [], ['host' => $host], $payloadHash) as $name => $value) {
            $request->setHeader($name, $value);
        }

        if ($body !== null) {
            $request->setBody($body);
        }

        $request->setTransferTimeout(3600);
        $request->setInactivityTimeout(60);
        $request->setBodySizeLimit(PHP_INT_MAX);

        return $this->http->request($request);
    }

    private function failure(string $method, string $path, Response $response, string $body = ''): StoreException
    {
        preg_match('#<Code>([^<]+)</Code>#', $body, $code);

        return new StoreException(sprintf('S3 %s %s: HTTP %d%s', $method, $path, $response->getStatus(), isset($code[1]) ? " {$code[1]}" : ''));
    }
}
