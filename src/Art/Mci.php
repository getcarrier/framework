<?php

declare(strict_types=1);

namespace Carrier\Art;

use Carrier\Carrier;
use Carrier\Config\BbsConfig;
use Carrier\Log\Logger;
use Carrier\Session\Session;
use Carrier\Terminal\PipeCodes;
use Tempest\Container\Singleton;

/**
 * Registry of MCI display codes: two-letter codes written as %UN in art or |UN in strings.
 *
 * The defaults follow ENiGMA½ (UN handle, UR real name, LO location, BN board name ...).
 * Add more with a method marked #[DisplayCode('XX')], or with register().
 */
#[Singleton]
final class Mci
{
    /** @var array<string, \Closure(Session): (string|int|float|null)> */
    private array $codes = [];

    public function __construct(
        private readonly BbsConfig $config,
        private readonly Logger $logger,
    ) {
        $this->registerDefaults();
    }

    /** @param \Closure(Session): (string|int|float|null) $resolver */
    public function register(string $code, \Closure $resolver): void
    {
        $this->codes[strtoupper($code)] = $resolver;
    }

    public function has(string $code): bool
    {
        return isset($this->codes[$code]);
    }

    /** @return list<string> */
    public function codes(): array
    {
        $codes = array_keys($this->codes);
        sort($codes);

        return $codes;
    }

    public function resolve(string $code, Session $session): ?string
    {
        $resolver = $this->codes[$code] ?? null;

        if ($resolver === null) {
            return null;
        }

        try {
            $value = $resolver($session);
        } catch (\Throwable $e) {
            $this->logger->warning('MCI code {code} failed: {error}', ['code' => $code, 'error' => $e]);

            return '';
        }

        return $value === null ? '' : (string) $value;
    }

    /**
     * Replace display codes in art or a template. View codes (%ET1) are left alone because
     * they end in digits; padding codes (|$R20 before |UN) are applied.
     *
     * @param array<string, string> $extra one-off values that win over registered codes
     */
    public function substitute(string $text, Session $session, array $extra = []): string
    {
        if (! str_contains($text, '%') && ! str_contains($text, '|')) {
            return $text;
        }

        return (string) preg_replace_callback(
            '/(\|\$([RLC])(\d\d))?([%|])([A-Z][A-Z0-9])(?!\d)/',
            function (array $m) use ($session, $extra): string {
                $code = $m[5];
                $value = $extra[$code] ?? $this->resolve($code, $session);

                if ($value === null) {
                    return $m[0];
                }

                $value = PipeCodes::escape($value);

                return $m[1] !== '' ? PipeCodes::pad($value, $m[2], (int) $m[3]) : $value;
            },
            $text,
        );
    }

    /**
     * Fill display codes drawn in a rendered canvas.
     *
     *   %UN.........   fixed field: the code plus its fill run (2+ of _ or .) is the width; nothing moves
     *   ....%BN....    fill on both sides: centred in the run
     *   %UN            inline: the rest of that row shifts to fit the value (rows below stay put)
     *
     * @param array<string, string> $extra
     */
    public function fill(Canvas $canvas, Session $session, array $extra = []): void
    {
        self::fillCanvas($canvas, fn (string $code): ?string => $extra[$code] ?? $this->resolve($code, $session));
    }

    /** @param \Closure(string): ?string $resolve */
    public static function fillCanvas(Canvas $canvas, \Closure $resolve): void
    {
        $height = $canvas->height();

        for ($y = 0; $y < $height; $y++) {
            $text = $canvas->text($y);

            if (! str_contains($text, '%') && ! str_contains($text, '|')) {
                continue;
            }

            preg_match_all('/[%|]([A-Z][A-Z0-9])(?!\d)/u', $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

            foreach (array_reverse($matches) as $match) {
                $value = $resolve($match[1][0]);

                if ($value !== null) {
                    self::place($canvas, mb_strlen(substr($text, 0, $match[0][1])), $y, $value);
                }
            }
        }
    }

    private static function place(Canvas $canvas, int $x, int $y, string $value): void
    {
        $attr = $canvas->attr($x, $y);
        $fill = $canvas->char($x + 3, $y);

        // A field needs at least two fill characters, so a full stop after a code stays prose.
        if (($fill === '_' || $fill === '.') && $canvas->char($x + 4, $y) === $fill) {
            $right = 0;

            while ($x + 3 + $right < $canvas->width && $canvas->char($x + 3 + $right, $y) === $fill) {
                $right++;
            }

            $left = 0;

            while ($x - $left - 1 >= 0 && $canvas->char($x - $left - 1, $y) === $fill) {
                $left++;
            }

            $start = $x - $left;
            $value = PipeCodes::pad($value, $left > 0 ? 'C' : 'R', $left + 3 + $right);

            foreach (mb_str_split($value) as $i => $char) {
                $canvas->put($start + $i, $y, $char, $canvas->attr($start + $i, $y));
            }

            return;
        }

        // Inline: lift the rest of the row, write the value, put the rest back after it.
        $rest = [];

        for ($i = $x + 3; $i < $canvas->width; $i++) {
            $rest[] = [$canvas->char($i, $y), $canvas->attr($i, $y)];
        }

        $chars = mb_str_split($value);

        foreach ($chars as $i => $char) {
            $canvas->put($x + $i, $y, $char, $attr);
        }

        $at = $x + count($chars);

        foreach ($rest as [$char, $cellAttr]) {
            $canvas->put($at++, $y, $char, $cellAttr);
        }

        for (; $at < $canvas->width; $at++) {
            $canvas->put($at, $y, ' ', Canvas::DEFAULT_ATTR);
        }
    }

    private function registerDefaults(): void
    {
        $user = static fn (Session $s) => $s->user;
        $config = $this->config;

        $this->codes = [
            // caller
            'UN' => static fn (Session $s) => $s->handle(),
            'UR' => static fn (Session $s) => $user($s)?->realName,
            'LO' => static fn (Session $s) => $user($s)?->location,
            'UE' => static fn (Session $s) => $user($s)?->email,
            'UI' => static fn (Session $s) => $user($s)?->key(),
            'UC' => static fn (Session $s) => $user($s)?->calls,
            'PS' => static fn (Session $s) => $user($s)?->posts,
            'SL' => static fn (Session $s) => $user($s)?->securityLevel,
            'SD' => static fn (Session $s) => $s->user !== null ? $s->level()->name : 'Guest',
            'UT' => static fn (Session $s) => $s->theme()->title(),
            'MS' => static fn (Session $s) => $user($s)?->createdAt?->format('Y-m-d'),
            'LD' => static fn (Session $s) => array_key_exists('last_login_at', $s->data)
                ? ($s->data['last_login_at']?->format('Y-m-d H:i') ?? 'first call!')
                : $user($s)?->lastLoginAt?->format('Y-m-d H:i'),
            'TL' => static fn (Session $s) => $s->minutesLeft() ?? '∞',
            'TR' => static fn (Session $s) => $s->minutesLeft() ?? '∞',
            'ON' => static fn (Session $s) => $s->minutesOnline(),
            // system
            'BN' => static fn () => $config->name,
            'SN' => static fn () => $config->sysop,
            'BL' => static fn () => $config->location,
            'BT' => static fn () => $config->tagline,
            'VN' => static fn () => Carrier::VERSION,
            'VL' => static fn () => 'Carrier v' . Carrier::VERSION,
            'OS' => static fn () => PHP_OS_FAMILY,
            'PV' => static fn () => PHP_VERSION,
            'DT' => static fn () => date($config->dateFormat),
            'CT' => static fn () => date($config->timeFormat),
            'DW' => static fn () => date('l'),
            'ND' => static fn (Session $s) => $s->node,
            'MN' => static fn () => $config->nodes,
            'AN' => static fn (Session $s) => count($s->nodes->online()),
            'UP' => static fn (Session $s) => self::duration($s->nodes->uptime()),
            // connection
            'IP' => static fn (Session $s) => preg_replace('/:\d+$/', '', $s->connection->remoteAddress()),
            'PR' => static fn (Session $s) => strtoupper($s->connection->protocol()),
            'TE' => static fn (Session $s) => $s->terminal->info->type,
            'EN' => static fn (Session $s) => $s->terminal->info->encoding->label(),
            'SW' => static fn (Session $s) => $s->terminal->info->cols,
            'SH' => static fn (Session $s) => $s->terminal->info->rows,
            'SZ' => static fn (Session $s) => $s->terminal->info->cols . 'x' . $s->terminal->info->rows,
            'BD' => static fn (Session $s) => $s->terminal->baud ?: 'max',
            'MD' => static fn (Session $s) => $s->activity,
        ];
    }

    public static function duration(int $seconds): string
    {
        $days = intdiv($seconds, 86400);
        $hours = intdiv($seconds % 86400, 3600);
        $minutes = intdiv($seconds % 3600, 60);

        return $days > 0 ? "{$days}d {$hours}h" : ($hours > 0 ? "{$hours}h {$minutes}m" : "{$minutes}m");
    }
}
