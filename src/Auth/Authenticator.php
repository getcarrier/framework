<?php

declare(strict_types=1);

namespace Carrier\Auth;

use Carrier\Transport\Address;
use Tempest\Container\Singleton;

use function Amp\delay;

/**
 * Verifies handles and passwords, and slows down guessing in three ways:
 *
 * - per address: an address (its host, whatever the port) that fails too often is refused for a while;
 * - per account: after a few failures on one handle, each further attempt on it waits longer first,
 *   up to {@see MAX_ACCOUNT_DELAY} seconds. It is a delay, not a lockout, so nobody can lock the
 *   sysop out by failing on purpose;
 * - every failed attempt waits {@see $failureDelay} seconds before answering.
 *
 * The waits suspend only the caller's own fiber.
 */
#[Singleton]
final class Authenticator
{
    private const int MAX_ADDRESS_FAILURES = 10;

    private const int WINDOW_SECONDS = 600;

    private const int FREE_ACCOUNT_FAILURES = 3;

    private const int MAX_ACCOUNT_DELAY = 30;

    /** Seconds every failed attempt waits before it answers. */
    public float $failureDelay = 1.0;

    private ?string $dummyHash = null;

    /** @var array<string, list<float>> host => failure times */
    private array $failures = [];

    /** @var array<string, list<float>> lowercased handle => failure times */
    private array $accountFailures = [];

    public function attempt(string $handle, #[\SensitiveParameter] string $password, string $address = ''): ?User
    {
        $host = Address::host($address);

        if ($this->isThrottled($host)) {
            return null;
        }

        $account = strtolower($handle);
        $wait = $this->accountDelay($account);

        if ($wait > 0) {
            delay($wait);
        }

        $user = User::findByHandle($handle);

        if ($user === null) {
            password_verify($password, $this->dummyHash ??= password_hash('carrier', PASSWORD_DEFAULT)); // even out timing
        } elseif ($user->checkPassword($password) && ! $user->setting('locked', false)) {
            unset($this->failures[$host], $this->accountFailures[$account]);

            if ($user->needsRehash()) {
                $user->setPassword($password);
                $user->save();
            }

            return $user;
        }

        $now = microtime(true);
        $this->failures[$host][] = $now;
        $this->accountFailures[$account][] = $now;

        if ($this->failureDelay > 0) {
            delay($this->failureDelay);
        }

        return null;
    }

    /** Whether $address (its host; the port is ignored) has failed too often recently. */
    public function isThrottled(string $address): bool
    {
        $host = Address::host($address);
        $recent = $this->recent($this->failures, $host);

        return count($recent) >= self::MAX_ADDRESS_FAILURES;
    }

    /** Seconds the next attempt on $handle waits: 0 for the first few failures, then 1, 2, 4 … up to the cap. */
    public function accountDelay(string $handle): int
    {
        $over = count($this->recent($this->accountFailures, strtolower($handle))) - self::FREE_ACCOUNT_FAILURES;

        return $over < 0 ? 0 : min(2 ** $over, self::MAX_ACCOUNT_DELAY);
    }

    /**
     * Failures within the window for $key, dropping older ones and forgetting keys with none left.
     *
     * @param array<string, list<float>> $buckets
     * @return list<float>
     */
    private function recent(array &$buckets, string $key): array
    {
        $cutoff = microtime(true) - self::WINDOW_SECONDS;
        $recent = array_values(array_filter($buckets[$key] ?? [], static fn (float $t) => $t > $cutoff));

        if ($recent === []) {
            unset($buckets[$key]);
        } else {
            $buckets[$key] = $recent;
        }

        return $recent;
    }
}
