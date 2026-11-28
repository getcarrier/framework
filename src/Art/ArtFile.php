<?php

declare(strict_types=1);

namespace Carrier\Art;

final readonly class ArtFile
{
    public function __construct(
        public string $path,
        /** UTF-8 text with escape sequences and pipe codes. */
        public string $text,
        public ?Sauce $sauce,
    ) {
    }

    public function width(): int
    {
        return $this->sauce?->width() ?? 80;
    }

    /** Drawn CP437 art (.ans, .asc ...) as opposed to flowing UTF-8 text (.pipe, .txt). */
    public function isCp437(): bool
    {
        return in_array(strtolower(pathinfo($this->path, PATHINFO_EXTENSION)), ArtRepository::CP437, true);
    }

    public function canvas(?string $text = null): Canvas
    {
        return AnsiInterpreter::render($text ?? $this->text, $this->width(), iceColors: $this->sauce?->iceColors() ?? false, immediateWrap: $this->isCp437());
    }
}
