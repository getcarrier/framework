<?php

declare(strict_types=1);

namespace App\Models;

use Tempest\Database\IsDatabaseModel;

final class Conference
{
    use IsDatabaseModel;

    public string $key;

    public string $name;

    public ?string $description = null;

    public ?string $acsRead = null;

    public int $sort = 0;
}
