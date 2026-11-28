<?php

declare(strict_types=1);

namespace App\Models;

use Tempest\Database\IsDatabaseModel;

final class PollOption
{
    use IsDatabaseModel;

    public int $pollId;

    public string $text;
}
