<?php

declare(strict_types=1);

namespace Carrier\Terminal;

/**
 * A terminal's answer to a query: a cursor position report (CSI r;c R)
 * or device attributes (CSI ? ... c / CSI = ... c).
 */
final readonly class Report
{
    public const string CURSOR = 'cursor';

    public const string ATTRIBUTES = 'attributes';

    /** @param list<int> $params */
    public function __construct(
        public string $kind,
        public array $params,
        public string $raw,
    ) {
    }

    public function row(): int
    {
        return $this->params[0] ?? 0;
    }

    public function col(): int
    {
        return $this->params[1] ?? 0;
    }

    /** CTerm answers DA with "=67;84;101;114;109;..." which spells "CTerm". */
    public function isCTerm(): bool
    {
        return $this->kind === self::ATTRIBUTES && str_starts_with($this->raw, "\e[=67;84;101;114;109");
    }
}
