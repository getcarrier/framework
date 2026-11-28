<?php

declare(strict_types=1);

namespace Carrier\Files;

/** What an upload may be: checked by the web listener before and while the bytes arrive. */
final readonly class UploadRules
{
    /** @param list<string> $extensions lowercase, without dots; [] allows any */
    public function __construct(
        public int $maxBytes,
        public array $extensions = [],
        public string $label = 'the board',
    ) {
    }

    public static function from(FilesConfig $config, ?int $maxBytes = null, ?array $extensions = null, string $label = 'the board'): self
    {
        return new self($maxBytes ?? $config->maxUploadBytes, $extensions ?? $config->extensions, $label);
    }

    public function allows(string $filename): bool
    {
        return $this->extensions === [] || in_array(FileName::extension($filename), $this->extensions, true);
    }

    /** ".zip,.txt" for a browser file picker's accept attribute. */
    public function accept(): string
    {
        return implode(',', array_map(static fn (string $extension) => '.' . $extension, $this->extensions));
    }
}
