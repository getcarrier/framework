<?php

declare(strict_types=1);

namespace Carrier\Acs;

/**
 * Recursive-descent parser for ACS strings. Precedence: ! binds tightest, then AND, then OR.
 *
 * Produces nested arrays: ['or', a, b], ['and', a, b], ['not', a], ['code', 'SL', 20, []].
 */
final class AcsParser
{
    private int $pos = 0;

    private readonly int $length;

    public function __construct(private readonly string $input)
    {
        $this->length = strlen($input);
    }

    public function parse(): array
    {
        $node = $this->or();
        $this->skipSpace();

        if ($this->pos < $this->length) {
            throw new AcsSyntaxError(sprintf('Unexpected "%s" at position %d in "%s"', $this->input[$this->pos], $this->pos + 1, $this->input));
        }

        return $node;
    }

    private function or(): array
    {
        $left = $this->and();

        while ($this->accept('|')) {
            $left = ['or', $left, $this->and()];
        }

        return $left;
    }

    private function and(): array
    {
        $left = $this->unary();

        while (true) {
            if ($this->accept('&')) {
                $left = ['and', $left, $this->unary()];
                continue;
            }

            $this->skipSpace();

            // Adjacent terms are ANDed: "GM[users] NC5".
            if ($this->pos < $this->length && ($this->peekCode() || in_array($this->input[$this->pos], ['!', '('], true))) {
                $left = ['and', $left, $this->unary()];
                continue;
            }

            return $left;
        }
    }

    private function unary(): array
    {
        if ($this->accept('!')) {
            return ['not', $this->unary()];
        }

        if ($this->accept('(')) {
            $node = $this->or();

            if (! $this->accept(')')) {
                throw new AcsSyntaxError("Missing ) in \"{$this->input}\"");
            }

            return $node;
        }

        return $this->code();
    }

    private function code(): array
    {
        $this->skipSpace();

        if (! $this->peekCode()) {
            throw new AcsSyntaxError(sprintf('Expected a code at position %d in "%s"', $this->pos + 1, $this->input));
        }

        $code = strtoupper(substr($this->input, $this->pos, 2));
        $this->pos += 2;
        $number = null;
        $list = [];

        if (preg_match('/\G\d+/', $this->input, $m, 0, $this->pos)) {
            $number = (int) $m[0];
            $this->pos += strlen($m[0]);
        } elseif ($this->pos < $this->length && $this->input[$this->pos] === '[') {
            $end = strpos($this->input, ']', $this->pos);

            if ($end === false) {
                throw new AcsSyntaxError("Missing ] in \"{$this->input}\"");
            }

            $inner = substr($this->input, $this->pos + 1, $end - $this->pos - 1);
            $list = array_values(array_filter(array_map(trim(...), explode(',', $inner)), static fn ($v) => $v !== ''));
            $this->pos = $end + 1;
        }

        return ['code', $code, $number, $list];
    }

    private function peekCode(): bool
    {
        return $this->pos + 1 < $this->length
            && ctype_alpha($this->input[$this->pos])
            && ctype_alpha($this->input[$this->pos + 1]);
    }

    private function accept(string $char): bool
    {
        $this->skipSpace();

        if ($this->pos < $this->length && $this->input[$this->pos] === $char) {
            $this->pos++;

            return true;
        }

        return false;
    }

    private function skipSpace(): void
    {
        while ($this->pos < $this->length && ctype_space($this->input[$this->pos])) {
            $this->pos++;
        }
    }
}
