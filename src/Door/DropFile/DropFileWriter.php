<?php

declare(strict_types=1);

namespace Carrier\Door\DropFile;

use Carrier\Carrier;
use Carrier\Session\Session;
use Carrier\Terminal\Cp437;

/**
 * Writes the classic door drop files. Layouts follow the Synchronet wiki references
 * (wiki.synchro.net/ref:door.sys, ref:door32.sys, ref:dorinfo1.def, ref:chain.txt).
 */
final class DropFileWriter
{
    public const array TYPES = ['door', 'door32', 'dorinfo', 'chain'];

    /** Legacy doors misbehave with more time than this. */
    private const int MAX_MINUTES = 546;

    public function write(string $type, Session $session, string $directory, int $commType = 0): string
    {
        is_dir($directory) || mkdir($directory, 0o775, true);

        [$file, $lines] = match (strtolower($type)) {
            'door', 'door.sys' => ['DOOR.SYS', $this->doorSys($session)],
            'door32', 'door32.sys' => ['DOOR32.SYS', $this->door32Sys($session, $commType)],
            'dorinfo', 'dorinfo1.def' => ['DORINFO' . strtoupper(dechex(min(15, $session->node))) . '.DEF', $this->dorinfo($session)],
            'chain', 'chain.txt' => ['CHAIN.TXT', $this->chainTxt($session)],
            default => throw new \InvalidArgumentException("Unknown drop file type [{$type}]"),
        };

        $path = rtrim($directory, '/') . '/' . $file;
        file_put_contents($path, Cp437::encode(implode("\r\n", array_map(strval(...), $lines)) . "\r\n"));

        return $path;
    }

    /** @return list<string|int> */
    public function door32Sys(Session $session, int $commType = 0): array
    {
        $user = $session->user();

        return [
            $commType,                                   // 1 comm type: 0 local, 1 serial, 2 telnet
            $commType === 0 ? 0 : -1,                    // 2 comm or socket handle
            38400,                                       // 3 baud
            $session->config->name . ' (Carrier ' . Carrier::VERSION . ')',           // 4 BBS name and version
            $user->key(),                                // 5 user record number
            $user->realName ?: $user->handle,            // 6 real name
            $user->handle,                               // 7 handle
            $user->securityLevel,                        // 8 security level
            $this->minutes($session),                    // 9 minutes left
            $session->terminal->info->ansi ? 1 : 0,      // 10 emulation: 0 ASCII, 1 ANSI
            $session->node,                              // 11 node
        ];
    }

    /** @return list<string|int> the 52-line GAP format */
    public function doorSys(Session $session): array
    {
        $user = $session->user();
        $minutes = $this->minutes($session);
        $last = $user->lastLoginAt?->format('m/d/y') ?? date('m/d/y');

        return [
            'COM0:', 38400, 8, $session->node, 38400, 'Y', 'N', 'Y', 'Y',
            $user->realName ?: $user->handle,            // 10
            $user->location ?: 'Unknown',
            '000-000-0000', '000-000-0000', '',
            $user->securityLevel,                        // 15
            $user->calls, $last, $minutes * 60, $minutes,
            $session->terminal->info->ansi ? 'GR' : 'NG', // 20
            $session->terminal->info->rows, 'N', '1', '1', '12/31/99',
            $user->key(), 'Z', 0, 0, 0, 9999,             // 26-31
            '01/01/90', $session->config->storage() . '/', $session->config->storage() . '/',
            $session->config->sysop,                      // 35
            $user->handle,                                // 36
            '00:00', 'Y', 'N', 'Y', 7, 0, $last, date('H:i'), date('H:i'),
            9999, 0, 0, 0, 'Carrier BBS', 0, $user->posts,
        ];
    }

    /** @return list<string|int> */
    public function dorinfo(Session $session): array
    {
        $user = $session->user();
        [$sysFirst, $sysLast] = $this->split($session->config->sysop);
        [$first, $last] = $this->split($user->handle);

        return [
            $session->config->name, $sysFirst, $sysLast, 'COM0', '38400 BAUD,N,8,1', 0,
            $first, $last, $user->location ?: 'Unknown',
            $session->terminal->info->ansi ? 1 : 0,
            $user->securityLevel, $this->minutes($session), -1,
        ];
    }

    /** @return list<string|int> WWIV CHAIN.TXT */
    public function chainTxt(Session $session): array
    {
        $user = $session->user();

        return [
            $user->key(), $user->handle, $user->realName ?: $user->handle, '', 21, 'M', 0,
            $user->lastLoginAt?->format('m/d/y') ?? date('m/d/y'),
            $session->terminal->info->cols, $session->terminal->info->rows, $user->securityLevel,
            $session->isSysop() ? 1 : 0, $session->isSysop() ? 1 : 0,
            $session->terminal->info->ansi ? 1 : 0, 1, $this->minutes($session) * 60,
            $session->config->storage() . '/', $session->config->storage() . '/', 'carrier.log', 'KB', 0,
            $session->config->name, $session->config->sysop, 0, 0, 0, 0, 0, 0, '8N1', 38400,
        ];
    }

    private function minutes(Session $session): int
    {
        return min(self::MAX_MINUTES, $session->minutesLeft() ?? self::MAX_MINUTES);
    }

    /** @return array{string, string} */
    private function split(string $name): array
    {
        $parts = preg_split('/\s+/', trim($name), 2) ?: [$name];

        return [$parts[0] ?? $name, $parts[1] ?? ''];
    }
}
