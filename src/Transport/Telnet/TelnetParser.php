<?php

declare(strict_types=1);

namespace Carrier\Transport\Telnet;

/**
 * Splits a telnet byte stream into data, option commands and subnegotiations.
 * State survives across chunks, so sequences may be split anywhere.
 */
final class TelnetParser
{
    private const int DATA = 0;
    private const int IAC = 1;
    private const int COMMAND = 2;
    private const int SB = 3;
    private const int SB_IAC = 4;

    private int $state = self::DATA;

    private int $command = 0;

    private string $sb = '';

    /** True once the peer sent any telnet command at all. */
    public bool $sawTelnet = false;

    /**
     * @return array{data: string, commands: list<array{int, int}>, subnegotiations: list<array{int, string}>}
     */
    public function feed(string $bytes): array
    {
        $data = '';
        $commands = [];
        $subs = [];
        $length = strlen($bytes);

        for ($i = 0; $i < $length; $i++) {
            $byte = ord($bytes[$i]);

            switch ($this->state) {
                case self::DATA:
                    if ($byte === Telnet::IAC) {
                        $this->state = self::IAC;
                    } else {
                        $data .= $bytes[$i];
                    }
                    break;

                case self::IAC:
                    $this->sawTelnet = true;

                    if ($byte === Telnet::IAC) {
                        $data .= "\xFF";
                        $this->state = self::DATA;
                    } elseif ($byte >= Telnet::WILL && $byte <= Telnet::DONT) {
                        $this->command = $byte;
                        $this->state = self::COMMAND;
                    } elseif ($byte === Telnet::SB) {
                        $this->sb = '';
                        $this->state = self::SB;
                    } else {
                        $this->state = self::DATA; // NOP, GA, AYT ... ignored
                    }
                    break;

                case self::COMMAND:
                    $commands[] = [$this->command, $byte];
                    $this->state = self::DATA;
                    break;

                case self::SB:
                    if ($byte === Telnet::IAC) {
                        $this->state = self::SB_IAC;
                    } elseif (strlen($this->sb) < 1024) {
                        $this->sb .= $bytes[$i];
                    }
                    break;

                case self::SB_IAC:
                    if ($byte === Telnet::SE) {
                        if ($this->sb !== '') {
                            $subs[] = [ord($this->sb[0]), substr($this->sb, 1)];
                        }
                        $this->state = self::DATA;
                    } elseif ($byte === Telnet::IAC) {
                        $this->sb .= "\xFF";
                        $this->state = self::SB;
                    } else {
                        $this->state = self::DATA; // malformed, resync
                    }
                    break;
            }
        }

        return ['data' => $data, 'commands' => $commands, 'subnegotiations' => $subs];
    }
}
