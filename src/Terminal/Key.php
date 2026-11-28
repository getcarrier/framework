<?php

declare(strict_types=1);

namespace Carrier\Terminal;

final readonly class Key
{
    public function __construct(
        public KeyCode $code,
        public string $char = '',
    ) {
    }

    public static function char(string $char): self
    {
        return new self(KeyCode::Char, $char);
    }

    public static function ctrl(string $letter): self
    {
        return new self(KeyCode::Ctrl, strtoupper($letter));
    }

    public function is(KeyCode ...$codes): bool
    {
        return in_array($this->code, $codes, true);
    }

    /** True for a printable character, optionally a specific one (case-insensitive). */
    public function isChar(?string $char = null): bool
    {
        if ($this->code !== KeyCode::Char) {
            return false;
        }

        return $char === null || mb_strtoupper($this->char) === mb_strtoupper($char);
    }

    public function isCtrl(string $letter): bool
    {
        return $this->code === KeyCode::Ctrl && $this->char === strtoupper($letter);
    }

    /** The character upper-cased, or '' for non-character keys. */
    public function upper(): string
    {
        return $this->code === KeyCode::Char ? mb_strtoupper($this->char) : '';
    }

    public function __toString(): string
    {
        return match ($this->code) {
            KeyCode::Char => $this->char,
            KeyCode::Ctrl => '^' . $this->char,
            default => '<' . $this->code->value . '>',
        };
    }
}
