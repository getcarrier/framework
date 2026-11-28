<?php

declare(strict_types=1);

namespace Carrier\Auth;

use Tempest\Container\Singleton;

/**
 * Verifies handles and passwords, with a per-address throttle against guessing.
 */
#[Singleton]
final class Authenticator
{
    private const int MAX_ATTEMPTS = 5;

    private const int WINDOW_SECONDS = 300;

    private ?string $dummyHash = null;

    /** @var array<string, list<float>> */
    private array $failures = [];

    public function attempt(string $handle, #[\SensitiveParameter] string $password, string $address = ''): ?User
    {
        if ($this->isThrottled($address)) {
            return null;
        }

        $user = User::findByHandle($handle);

        if ($user === null) {
            password_verify($password, $this->dummyHash ??= password_hash('carrier', PASSWORD_DEFAULT)); // even out timing
        } elseif ($user->checkPassword($password) && ! $user->setting('locked', false)) {
            unset($this->failures[$address]);

            if ($user->needsRehash()) {
                $user->setPassword($password);
                $user->save();
            }

            return $user;
        }

        $this->failures[$address][] = microtime(true);

        return null;
    }

    public function isThrottled(string $address): bool
    {
        $cutoff = microtime(true) - self::WINDOW_SECONDS;
        $this->failures[$address] = array_values(array_filter($this->failures[$address] ?? [], static fn (float $t) => $t > $cutoff));

        return count($this->failures[$address]) >= self::MAX_ATTEMPTS;
    }
}
