<?php

declare(strict_types=1);

use Carrier\Files\FilesConfig;
use Carrier\Files\Storage\LocalStore;
use Carrier\Files\Storage\S3Store;

use function Tempest\env;
use function Tempest\root_path;

$megabytes = static fn (string $key, int $default): int => (int) round((float) env($key, $default) * 1024 * 1024);
$list = static fn (string $key): array => array_values(array_filter(array_map(trim(...), explode(',', (string) env($key, '')))));

// "local" is a folder on this machine. "s3" exists once FILES_S3_BUCKET is set: AWS, or any
// S3-compatible service through FILES_S3_ENDPOINT (Cloudflare R2, MinIO, Backblaze B2).
$stores = ['local' => new LocalStore(root_path((string) env('FILES_ROOT', 'storage/files')))];

if (env('FILES_S3_BUCKET') !== null) {
    $stores['s3'] = new S3Store(
        bucket: (string) env('FILES_S3_BUCKET'),
        region: (string) env('FILES_S3_REGION', 'us-east-1'),
        accessKey: (string) env('FILES_S3_KEY', ''),
        secretKey: (string) env('FILES_S3_SECRET', ''),
        endpoint: env('FILES_S3_ENDPOINT'),
        prefix: (string) env('FILES_S3_PREFIX', ''),
    );
}

return new FilesConfig(
    stores: $stores,
    publicUrl: env('WEB_PUBLIC_URL'),
    maxUploadBytes: $megabytes('FILES_MAX_UPLOAD_MB', 10),
    extensions: env('FILES_EXTENSIONS') === '*' ? [] : ($list('FILES_EXTENSIONS') ?: new FilesConfig()->extensions),
    dailyDownloadBytes: $megabytes('FILES_DAILY_MB', 50),
    dailyDownloadFiles: (int) env('FILES_DAILY_FILES', 20),
    ratio: (int) env('FILES_RATIO', 0),
    ratioFreeBytes: $megabytes('FILES_RATIO_FREE_MB', 5),
    validateUploads: (bool) env('FILES_VALIDATE_UPLOADS', true),
    scanCommand: array_values(array_filter(explode(' ', (string) env('FILES_SCAN_COMMAND', '')))),
    linkMinutes: (int) env('FILES_LINK_MINUTES', 15),
);
