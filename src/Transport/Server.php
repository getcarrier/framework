<?php

declare(strict_types=1);

namespace Carrier\Transport;

/** A listener that accepts callers and hands each one to the session handler. */
interface Server
{
    public function name(): string;

    public function address(): string;

    public function start(): void;

    public function stop(): void;
}
