<?php

declare(strict_types=1);

return [
    'name' => 'Amber',
    'description' => 'A warm monochrome monitor',
    'extends' => 'default',

    'header' => "|06\u{2584}\u{2584} |14{title} |06{rule}|07\r\n",
    'menu.header' => "|06\u{250C}{rule}\u{2510}\r\n|06\u{2502}|14 {bbs} |08\u{00B7} |14{title}{pad}|06\u{2502}\r\n|06\u{2514}{rule}\u{2518}|07\r\n",
    'menu.item' => ' |06[|14{key}|06] |06{label}',
    'menu.prompt' => "\r\n|06[|14|TL|06 min] |14{title} |06\u{00BB} |14",
    'menu.normal' => '|06|16',
    'menu.focus' => '|00|22',
    'pause' => '|06[ |14Press any key |06]|07',
];
