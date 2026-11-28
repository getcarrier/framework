<?php

declare(strict_types=1);

namespace Carrier\Auth;

use DateTimeImmutable;
use Tempest\Database\IsDatabaseModel;

/**
 * A caller's account.
 */
final class User
{
    use IsDatabaseModel;

    public string $handle;

    /** Always a hash; use setPassword() to change it. */
    public string $password = '';

    public ?string $realName = null;

    public ?string $location = null;

    public ?string $email = null;

    public int $securityLevel = 20;

    /** Single-letter flags, e.g. "AB". */
    public string $flags = '';

    /** @var list<string> */
    public array $groups = [];

    public int $calls = 0;

    public int $posts = 0;

    public int $minutesToday = 0;

    /** The day minutesToday counts (Y-m-d). */
    public ?string $minutesDate = null;

    /** @var array<string, mixed> */
    public array $settings = [];

    public ?DateTimeImmutable $lastLoginAt = null;

    public ?DateTimeImmutable $createdAt = null;

    public static function findByHandle(string $handle): ?self
    {
        return self::select()->whereRaw('lower(handle) = ?', mb_strtolower(trim($handle)))->first();
    }

    public static function register(string $handle, #[\SensitiveParameter] string $password, int $level, array $groups = ['users'], mixed ...$fields): self
    {
        $user = new self();
        $user->handle = $handle;
        $user->setPassword($password);
        $user->securityLevel = $level;
        $user->groups = $groups;
        $user->createdAt = new DateTimeImmutable();

        foreach ($fields as $field => $value) {
            $user->{$field} = $value;
        }

        return $user->save();
    }

    public function setPassword(#[\SensitiveParameter] string $password): void
    {
        $this->password = password_hash($password, self::algorithm());
    }

    public function checkPassword(#[\SensitiveParameter] string $password): bool
    {
        return password_verify($password, $this->password);
    }

    public function needsRehash(): bool
    {
        return password_needs_rehash($this->password, self::algorithm());
    }

    public function hasFlag(string $flag): bool
    {
        return str_contains(strtoupper($this->flags), strtoupper($flag));
    }

    public function inGroup(string $group): bool
    {
        return in_array(strtolower($group), array_map(strtolower(...), $this->groups), true);
    }

    public function setting(string $key, mixed $default = null): mixed
    {
        return $this->settings[$key] ?? $default;
    }

    public function putSetting(string $key, mixed $value): void
    {
        $this->settings[$key] = $value;
    }

    /** Minutes already used today. */
    public function minutesUsedToday(): int
    {
        return $this->minutesDate === date('Y-m-d') ? $this->minutesToday : 0;
    }

    public function key(): int
    {
        return (int) $this->id->value;
    }

    private static function algorithm(): string|int|null
    {
        return defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
    }
}
