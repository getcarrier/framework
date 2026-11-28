<?php

declare(strict_types=1);

use Tempest\Database\Config\SQLiteConfig;

use function Tempest\env;
use function Tempest\root_path;

$path = env('DB_DATABASE', 'storage/carrier.sqlite');

return new SQLiteConfig(path: str_starts_with($path, '/') ? $path : root_path($path));
