<?php

declare(strict_types=1);

namespace Carrier\Files;

/** An upload one caller has been asked for. The web listener fills it; the caller's fiber waits on it. */
final class UploadTicket
{
    public UploadState $state = UploadState::Waiting;

    /** Bytes received so far, and the size the browser announced. */
    public int $received = 0;

    public ?int $expected = null;

    public ?string $name = null;

    public ?UploadedFile $file = null;

    /** Why the upload was refused or failed, for the caller. */
    public ?string $error = null;

    public function __construct(
        public readonly string $token,
        public readonly UploadRules $rules,
        public readonly float $expiresAt,
    ) {
    }

    public function expired(): bool
    {
        return $this->state === UploadState::Waiting && microtime(true) > $this->expiresAt;
    }

    public function finished(): bool
    {
        return in_array($this->state, [UploadState::Done, UploadState::Failed, UploadState::Cancelled], true);
    }
}
