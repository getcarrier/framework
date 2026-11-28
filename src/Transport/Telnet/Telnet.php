<?php

declare(strict_types=1);

namespace Carrier\Transport\Telnet;

/** Telnet command and option bytes (RFC 854, 856, 857, 858, 1073, 1091, 1572). */
final class Telnet
{
    public const int SE = 240;
    public const int NOP = 241;
    public const int AYT = 246;
    public const int GA = 249;
    public const int SB = 250;
    public const int WILL = 251;
    public const int WONT = 252;
    public const int DO = 253;
    public const int DONT = 254;
    public const int IAC = 255;

    public const int BINARY = 0;
    public const int ECHO = 1;
    public const int SGA = 3;
    public const int TTYPE = 24;
    public const int NAWS = 31;
    public const int NEW_ENVIRON = 39;

    public const int TTYPE_IS = 0;
    public const int TTYPE_SEND = 1;

    public static function command(int $command, int $option): string
    {
        return chr(self::IAC) . chr($command) . chr($option);
    }

    public static function subnegotiation(int $option, string $payload): string
    {
        return chr(self::IAC) . chr(self::SB) . chr($option)
            . str_replace("\xFF", "\xFF\xFF", $payload)
            . chr(self::IAC) . chr(self::SE);
    }

    /** Escape data for the wire: 0xFF is doubled in every mode, binary included. */
    public static function escape(string $data): string
    {
        return str_replace("\xFF", "\xFF\xFF", $data);
    }
}
