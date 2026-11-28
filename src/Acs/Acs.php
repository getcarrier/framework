<?php

declare(strict_types=1);

namespace Carrier\Acs;

use Carrier\Session\Session;
use Carrier\Terminal\Encoding;
use Tempest\Container\Singleton;

/**
 * Access condition strings, ENiGMA½ style.
 *
 *   SL20            security level >= 20       FL[A,B]  has flag A or B
 *   GM[sysops]      in group                   NC10     at least 10 calls
 *   SC              secure connection (SSH)    PR[web]  connected over the web
 *   (SL50 | SY) & !NN1    operators: ! (not), & or adjacency (and), | (or), parentheses
 *
 * Codes are two letters followed by an optional number or [comma,list]. Applications add
 * their own with a method marked #[AccessCheck('XX')], or with extend().
 */
#[Singleton]
final class Acs
{
    /** @var array<string, \Closure(Session, ?int, list<string>): bool> */
    private array $checks = [];

    /** @var array<string, array> parsed expressions */
    private array $cache = [];

    public function __construct()
    {
        $this->registerDefaults();
    }

    /** @param \Closure(Session, ?int, list<string>): bool $check */
    public function extend(string $code, \Closure $check): void
    {
        $this->checks[strtoupper($code)] = $check;
    }

    public function check(string $acs, Session $session): bool
    {
        $acs = trim($acs);

        if ($acs === '') {
            return true;
        }

        $ast = $this->cache[$acs] ??= (new AcsParser($acs))->parse();

        return $this->evaluate($ast, $session);
    }

    /** Validate syntax and codes, returning an error message or null. */
    public function validate(string $acs): ?string
    {
        try {
            $this->collectCodes((new AcsParser($acs))->parse(), $codes);
        } catch (AcsSyntaxError $e) {
            return $e->getMessage();
        }

        foreach ($codes ?? [] as $code) {
            if (! isset($this->checks[$code])) {
                return "Unknown ACS code {$code}";
            }
        }

        return null;
    }

    private function evaluate(array $node, Session $session): bool
    {
        return match ($node[0]) {
            'or' => $this->evaluate($node[1], $session) || $this->evaluate($node[2], $session),
            'and' => $this->evaluate($node[1], $session) && $this->evaluate($node[2], $session),
            'not' => ! $this->evaluate($node[1], $session),
            'code' => $this->code($node[1], $node[2], $node[3], $session),
        };
    }

    /** @param list<string> $list */
    private function code(string $code, ?int $number, array $list, Session $session): bool
    {
        $check = $this->checks[$code] ?? null;

        // Unknown codes deny: a typo must never open a door.
        return $check !== null && $check($session, $number, $list);
    }

    private function collectCodes(array $node, ?array &$codes): void
    {
        $codes ??= [];

        if ($node[0] === 'code') {
            $codes[] = $node[1];

            return;
        }

        foreach (array_slice($node, 1) as $child) {
            $this->collectCodes($child, $codes);
        }
    }

    private function registerDefaults(): void
    {
        $user = static fn (Session $s) => $s->user;
        $inList = static fn (string $value, array $list) => in_array(strtolower($value), array_map(strtolower(...), $list), true);

        $this->checks = [
            'SL' => static fn (Session $s, ?int $n) => ($s->user?->securityLevel ?? 0) >= (int) $n,
            'SY' => static fn (Session $s) => $s->isSysop(),
            'LI' => static fn (Session $s) => $s->user !== null,
            'ID' => static fn (Session $s, ?int $n, array $l) => $s->user !== null && ($l === [] ? $s->user->key() === $n : in_array((string) $s->user->key(), $l, true)),
            'FL' => static fn (Session $s, ?int $n, array $l) => $s->user !== null && array_any($l, static fn (string $f) => $s->user->hasFlag($f)),
            'GM' => static fn (Session $s, ?int $n, array $l) => $s->user !== null && array_any($l, static fn (string $g) => $s->user->inGroup($g)),
            'NC' => static fn (Session $s, ?int $n) => ($user($s)?->calls ?? 0) >= (int) $n,
            'NP' => static fn (Session $s, ?int $n) => ($user($s)?->posts ?? 0) >= (int) $n,
            'AA' => static fn (Session $s, ?int $n) => $s->user?->createdAt !== null && $s->user->createdAt->diff(new \DateTimeImmutable())->days >= (int) $n,
            'ML' => static fn (Session $s, ?int $n) => ($s->minutesLeft() ?? PHP_INT_MAX) >= (int) $n,
            'SC' => static fn (Session $s) => $s->connection->isSecure(),
            'NN' => static fn (Session $s, ?int $n, array $l) => $l === [] ? $s->node === $n : in_array((string) $s->node, $l, true),
            'PR' => static fn (Session $s, ?int $n, array $l) => $inList($s->connection->protocol(), $l),
            'WD' => static fn (Session $s, ?int $n, array $l) => $l === [] ? (int) date('w') === $n : in_array(date('w'), $l, true),
            'MM' => static fn (Session $s, ?int $n) => ((int) date('G') * 60 + (int) date('i')) >= (int) $n,
            'TW' => static fn (Session $s, ?int $n) => $s->terminal->info->cols >= (int) $n,
            'TH' => static fn (Session $s, ?int $n) => $s->terminal->info->rows >= (int) $n,
            'EC' => static fn (Session $s, ?int $n) => ($s->terminal->info->encoding === Encoding::Utf8 ? 1 : 0) === (int) $n,
            'AN' => static fn (Session $s) => $s->terminal->info->ansi,
            'TT' => static fn (Session $s, ?int $n, array $l) => $inList($s->terminal->info->type, $l),
        ];
    }
}
