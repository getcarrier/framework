<?php

declare(strict_types=1);

/*
| Theme strings. Any key can be overridden in another theme; missing keys fall back to this one.
| Art lives next to this file in art/. Pipe codes: |00-|15 foreground, |16-|23 background.
*/
return [
    'name' => 'Neon',
    'description' => 'Cyan phosphor on black (default)',

    'header' => "|03\u{2584}\u{2584} |15{title} |03{rule}|07\r\n",
    'pause' => '|08[ |07Press any key |08]|07',
    'password_char' => '*',

    'menu.header' => "|03\u{250C}{rule}\u{2510}\r\n|03\u{2502}|15 {bbs} |08\u{00B7} |11{title}{pad}|03\u{2502}\r\n|03\u{2514}{rule}\u{2518}|07\r\n",
    'menu.item' => ' |03[|15{key}|03] |07{label}',
    'menu.prompt' => "\r\n|08[|07|TL|08 min] |11{title} |03\u{00BB} |15",
    'menu.normal' => '|07|16',
    'menu.focus' => '|15|19',
];
