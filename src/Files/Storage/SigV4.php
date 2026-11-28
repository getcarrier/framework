<?php

declare(strict_types=1);

namespace Carrier\Files\Storage;

use DateTimeImmutable;
use DateTimeZone;

/**
 * AWS Signature Version 4 for S3: signed request headers, and presigned URLs.
 * https://docs.aws.amazon.com/AmazonS3/latest/API/sig-v4-authenticating-requests.html
 */
final readonly class SigV4
{
    public const string UNSIGNED = 'UNSIGNED-PAYLOAD';

    public function __construct(
        private string $accessKey,
        #[\SensitiveParameter] private string $secretKey,
        private string $region,
        private string $service = 's3',
    ) {
    }

    /**
     * Headers to add to a request: x-amz-date, x-amz-content-sha256 and Authorization.
     *
     * @param array<string, string> $query
     * @param array<string, string> $headers lowercase names; host is required
     * @return array<string, string>
     */
    public function sign(string $method, string $uri, array $query, array $headers, string $payloadHash, ?DateTimeImmutable $now = null): array
    {
        $time = self::utc($now);
        $headers['x-amz-date'] = $time->format('Ymd\THis\Z');
        $headers['x-amz-content-sha256'] = $payloadHash;
        ksort($headers);
        $signed = implode(';', array_keys($headers));
        $canonicalHeaders = implode('', array_map(static fn (string $name, string $value) => $name . ':' . trim($value) . "\n", array_keys($headers), $headers));
        $canonical = implode("\n", [$method, $uri, self::query($query), $canonicalHeaders, $signed, $payloadHash]);
        $scope = $this->scope($time);

        return [
            'x-amz-date' => $headers['x-amz-date'],
            'x-amz-content-sha256' => $payloadHash,
            'authorization' => sprintf(
                'AWS4-HMAC-SHA256 Credential=%s/%s, SignedHeaders=%s, Signature=%s',
                $this->accessKey,
                $scope,
                $signed,
                $this->signature($time, $scope, $canonical),
            ),
        ];
    }

    /**
     * A query string that authorises a GET of $uri on $host for $seconds.
     *
     * @param array<string, string> $query extra parameters, e.g. response-content-disposition
     */
    public function presign(string $host, string $uri, int $seconds, array $query = [], ?DateTimeImmutable $now = null): string
    {
        $time = self::utc($now);
        $scope = $this->scope($time);
        $query += [
            'X-Amz-Algorithm' => 'AWS4-HMAC-SHA256',
            'X-Amz-Credential' => $this->accessKey . '/' . $scope,
            'X-Amz-Date' => $time->format('Ymd\THis\Z'),
            'X-Amz-Expires' => (string) $seconds,
            'X-Amz-SignedHeaders' => 'host',
        ];
        $canonical = implode("\n", ['GET', $uri, self::query($query), "host:{$host}\n", 'host', self::UNSIGNED]);

        return self::query($query) . '&X-Amz-Signature=' . $this->signature($time, $scope, $canonical);
    }

    /** "/a b/c" becomes "/a%20b/c": each segment encoded once, slashes kept. */
    public static function encodePath(string $path): string
    {
        return implode('/', array_map(rawurlencode(...), explode('/', $path)));
    }

    /** @param array<string, string> $query */
    public static function query(array $query): string
    {
        ksort($query, SORT_STRING);

        return implode('&', array_map(static fn (string $name, string $value) => rawurlencode($name) . '=' . rawurlencode($value), array_keys($query), $query));
    }

    private function scope(DateTimeImmutable $time): string
    {
        return $time->format('Ymd') . "/{$this->region}/{$this->service}/aws4_request";
    }

    private function signature(DateTimeImmutable $time, string $scope, string $canonical): string
    {
        $toSign = implode("\n", ['AWS4-HMAC-SHA256', $time->format('Ymd\THis\Z'), $scope, hash('sha256', $canonical)]);
        $key = hash_hmac('sha256', $time->format('Ymd'), 'AWS4' . $this->secretKey, true);

        foreach ([$this->region, $this->service, 'aws4_request'] as $part) {
            $key = hash_hmac('sha256', $part, $key, true);
        }

        return hash_hmac('sha256', $toSign, $key);
    }

    private static function utc(?DateTimeImmutable $now): DateTimeImmutable
    {
        return ($now ?? new DateTimeImmutable())->setTimezone(new DateTimeZone('UTC'));
    }
}
