<?php

/*
 * An external door, the way doors have always worked: a separate program that reads a drop
 * file and talks to the caller over stdin/stdout. The BBS writes DOOR32.SYS and pipes the
 * caller in. Nothing here depends on Carrier, so any language works the same way.
 *
 * The caller's terminal is in raw mode on the BBS side, so this program echoes keys itself.
 */

declare(strict_types=1);

$dropFile = $argv[1] ?? getenv('CARRIER_DROPFILE');
$lines = is_string($dropFile) && is_file($dropFile) ? file($dropFile, FILE_IGNORE_NEW_LINES) : [];
$handle = trim($lines[6] ?? 'stranger');
$minutes = (int) ($lines[8] ?? 0);
$node = (int) ($lines[10] ?? 1);
$ansi = ($lines[9] ?? '1') !== '0';

$color = static fn (string $code): string => $ansi ? "\e[{$code}m" : '';
$out = static function (string $text): void {
    fwrite(STDOUT, str_replace("\n", "\r\n", $text));
    fflush(STDOUT);
};

$readLine = static function () use ($out): string {
    $line = '';

    while (($char = fgetc(STDIN)) !== false) {
        if ($char === "\r" || $char === "\n") {
            $out("\n");

            return $line;
        }

        if ($char === "\x7f" || $char === "\x08") {
            if ($line !== '') {
                $line = mb_substr($line, 0, -1);
                $out("\x08 \x08");
            }

            continue;
        }

        if (ord($char) >= 32) {
            $line .= $char;
            $out($char);
        }
    }

    return $line;
};

$fortunes = [
    'A long transfer completes only for those who wait for the final ACK.',
    'Your carrier is strong today. Someone will page you before midnight.',
    'Beware of line noise disguised as good advice.',
    'The sysop sees all, but forgives most.',
    'You will find a rare door game hidden in an old BBS list.',
    'Upload something kind and your ratio will follow.',
    'An unexpected ANSI will make you smile.',
    'Do not trust a modem that answers on the first ring.',
];

$out($ansi ? "\e[2J\e[H" : "\n");
$out($color('1;35') . "  ~~~ The Oracle ~~~\n\n" . $color('0;37'));
$out("  Greetings, {$color('1;36')}{$handle}{$color('0;37')}, caller on node {$node}.\n");
$out("  You have {$minutes} minutes left. The Oracle will not keep you long.\n\n");

while (true) {
    $out("  Ask a question (or press Enter to leave): {$color('1;33')}");
    $question = trim($readLine());
    $out($color('0;37'));

    if ($question === '') {
        break;
    }

    $fortune = $fortunes[abs(crc32(strtolower($question) . date('Y-m-d'))) % count($fortunes)];
    $out("\n  The Oracle gazes into the static...\n");
    usleep(700_000);
    $out("  {$color('1;32')}\"{$fortune}\"{$color('0;37')}\n\n");
}

$out("\n  The Oracle fades back into the noise.\n");
usleep(500_000);
