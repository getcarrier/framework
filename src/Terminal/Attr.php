<?php

declare(strict_types=1);

namespace Carrier\Terminal;

/**
 * A text attribute in DOS/CGA terms: foreground 0-15, background 0-15 (8-15 = iCE), blink.
 * Colour numbers are the pipe-code numbers (1 = blue, 4 = red), not SGR numbers.
 */
final class Attr
{
    /** CGA colour index => SGR colour offset. */
    public const array CGA_TO_SGR = [0, 4, 2, 6, 1, 5, 3, 7];

    /** SGR colour offset => CGA colour index. */
    public const array SGR_TO_CGA = [0, 4, 2, 6, 1, 5, 3, 7];

    public function __construct(
        public int $fg = 7,
        public int $bg = 0,
        public bool $blink = false,
    ) {
    }

    public static function fromPacked(int $packed): self
    {
        return new self($packed & 0x0F, ($packed >> 4) & 0x0F, (bool) ($packed & 0x100));
    }

    public function pack(): int
    {
        return ($this->fg & 0x0F) | (($this->bg & 0x0F) << 4) | ($this->blink ? 0x100 : 0);
    }

    public function copy(): self
    {
        return clone $this;
    }

    public function reset(): void
    {
        $this->fg = 7;
        $this->bg = 0;
        $this->blink = false;
    }

    public function isDefault(): bool
    {
        return $this->fg === 7 && $this->bg === 0 && ! $this->blink;
    }

    /**
     * Apply SGR parameters (as from ESC[...m) to this attribute.
     *
     * @param list<int> $params
     */
    public function applySgr(array $params): void
    {
        if ($params === []) {
            $params = [0];
        }

        $count = count($params);

        for ($i = 0; $i < $count; $i++) {
            $p = $params[$i];

            match (true) {
                $p === 0 => $this->reset(),
                $p === 1 => $this->fg |= 8,
                $p === 2, $p === 22 => $this->fg &= 7,
                $p === 5, $p === 6 => $this->blink = true,
                $p === 25 => $this->blink = false,
                $p === 7 => [$this->fg, $this->bg] = [$this->bg & 7, $this->fg & 7],
                $p >= 30 && $p <= 37 => $this->fg = ($this->fg & 8) | self::SGR_TO_CGA[$p - 30],
                $p === 39 => $this->fg = ($this->fg & 8) | 7,
                $p >= 40 && $p <= 47 => $this->bg = ($this->bg & 8) | self::SGR_TO_CGA[$p - 40],
                $p === 49 => $this->bg = 0,
                $p >= 90 && $p <= 97 => $this->fg = 8 | self::SGR_TO_CGA[$p - 90],
                $p >= 100 && $p <= 107 => $this->bg = 8 | self::SGR_TO_CGA[$p - 100],
                ($p === 38 || $p === 48) && ($params[$i + 1] ?? null) === 5 => $this->apply256($p, $params[$i + 2] ?? 0, $i),
                default => null,
            };
        }
    }

    private function apply256(int $which, int $index, int &$i): void
    {
        $i += 2;

        if ($index < 16) {
            $cga = self::SGR_TO_CGA[$index & 7] | ($index & 8);
            $which === 38 ? $this->fg = $cga : $this->bg = $cga;
        }
    }

    /**
     * The SGR sequence that selects this attribute from any state.
     *
     * Black backgrounds are left to the terminal's default background, so art blends into
     * the rest of the screen.
     */
    public function sgr(ColorMode $mode = ColorMode::Aixterm): string
    {
        $codes = ['0'];
        $fg = $this->fg & 0x0F;
        $bg = $this->bg & 0x0F;

        match ($mode) {
            ColorMode::Xterm256 => array_push($codes, '38;5;' . ColorMode::XTERM_256[$fg]),
            ColorMode::TrueColor => array_push($codes, '38;2;' . implode(';', ColorMode::VGA[$fg])),
            ColorMode::Aixterm => array_push($codes, (string) (($fg & 8 ? 90 : 30) + self::CGA_TO_SGR[$fg & 7])),
            ColorMode::Bold, ColorMode::CTerm => array_push($codes, ...[...($fg & 8 ? ['1'] : []), (string) (30 + self::CGA_TO_SGR[$fg & 7])]),
        };

        if ($bg !== 0) {
            match ($mode) {
                ColorMode::Xterm256 => array_push($codes, '48;5;' . ColorMode::XTERM_256[$bg]),
                ColorMode::TrueColor => array_push($codes, '48;2;' . implode(';', ColorMode::VGA[$bg])),
                ColorMode::Aixterm => array_push($codes, (string) (($bg & 8 ? 100 : 40) + self::CGA_TO_SGR[$bg & 7])),
                ColorMode::CTerm => array_push($codes, ...[...($bg & 8 ? ['5'] : []), (string) (40 + self::CGA_TO_SGR[$bg & 7])]),
                ColorMode::Bold => array_push($codes, (string) (40 + self::CGA_TO_SGR[$bg & 7])),
            };
        }

        if ($this->blink && $mode !== ColorMode::CTerm) { // under ?33h SGR 5 means a bright background
            $codes[] = '5';
        }

        return "\e[" . implode(';', $codes) . 'm';
    }
}
