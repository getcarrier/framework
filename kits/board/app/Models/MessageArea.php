<?php

declare(strict_types=1);

namespace App\Models;

use Tempest\Database\IsDatabaseModel;

final class MessageArea
{
    use IsDatabaseModel;

    public int $conferenceId;

    public string $key;

    public string $name;

    public ?string $description = null;

    public ?string $acsRead = null;

    public ?string $acsWrite = null;

    public bool $anonymous = false;

    public int $sort = 0;

    public function key(): int
    {
        return (int) $this->id->value;
    }

    public function messageCount(): int
    {
        return Message::count()->where('areaId = ?', $this->key())->execute();
    }

    public function unreadFor(int $userId): int
    {
        return Message::count()->where('areaId = ? AND id > ?', $this->key(), MessagePointer::lastRead($userId, $this->key()))->execute();
    }

    public function newestId(): int
    {
        return (int) (Message::select()->where('areaId = ?', $this->key())->max('id') ?? 0);
    }
}
