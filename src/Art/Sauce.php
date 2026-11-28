<?php

declare(strict_types=1);

namespace Carrier\Art;

use Carrier\Terminal\Cp437;

/**
 * SAUCE 00 metadata record (https://www.acid.org/info/sauce/sauce.htm).
 *
 * Layout: [content][0x1A]["COMNT" + N*64 bytes][128-byte record].
 */
final readonly class Sauce
{
    public const int DATATYPE_CHARACTER = 1;

    public const int FILETYPE_ASCII = 0;

    public const int FILETYPE_ANSI = 1;

    public const int FLAG_ICE = 0x01;

    /** @param list<string> $comments */
    public function __construct(
        public string $title = '',
        public string $author = '',
        public string $group = '',
        public string $date = '',
        public int $fileSize = 0,
        public int $dataType = self::DATATYPE_CHARACTER,
        public int $fileType = self::FILETYPE_ANSI,
        public int $tinfo1 = 80,
        public int $tinfo2 = 0,
        public int $tinfo3 = 0,
        public int $tinfo4 = 0,
        public int $flags = 0,
        public string $font = 'IBM VGA',
        public array $comments = [],
    ) {
    }

    public static function read(string $bytes): ?self
    {
        $length = strlen($bytes);

        if ($length < 128 || substr($bytes, $length - 128, 7) !== 'SAUCE00') {
            return null;
        }

        $record = substr($bytes, $length - 128);
        $text = static fn (int $offset, int $size): string => rtrim(Cp437::decode(explode("\0", substr($record, $offset, $size))[0]), ' ');
        $fields = unpack('VfileSize/CdataType/CfileType/vt1/vt2/vt3/vt4/Ccomments/Cflags', $record, 90);
        $comments = [];

        if ($fields['comments'] > 0) {
            $start = $length - 128 - 5 - $fields['comments'] * 64;

            if ($start >= 0 && substr($bytes, $start, 5) === 'COMNT') {
                foreach (str_split(substr($bytes, $start + 5, $fields['comments'] * 64), 64) as $line) {
                    $comments[] = rtrim(Cp437::decode($line), " \0");
                }
            }
        }

        return new self(
            title: $text(7, 35),
            author: $text(42, 20),
            group: $text(62, 20),
            date: $text(82, 8),
            fileSize: $fields['fileSize'],
            dataType: $fields['dataType'],
            fileType: $fields['fileType'],
            tinfo1: $fields['t1'],
            tinfo2: $fields['t2'],
            tinfo3: $fields['t3'],
            tinfo4: $fields['t4'],
            flags: $fields['flags'],
            font: rtrim(substr($record, 106, 22), "\0 "),
            comments: $comments,
        );
    }

    /** The art itself: everything before the SAUCE block and the EOF marker. */
    public static function strip(string $bytes): string
    {
        $sauce = self::read($bytes);

        if ($sauce !== null) {
            $cut = strlen($bytes) - 128 - ($sauce->comments !== [] ? 5 + count($sauce->comments) * 64 : 0);
            $bytes = substr($bytes, 0, max(0, $cut));
        }

        $eof = strpos($bytes, "\x1A");

        return $eof === false ? $bytes : substr($bytes, 0, $eof);
    }

    /** Character width for ANSI/ASCII art; 0 in the record means 80. */
    public function width(): int
    {
        return $this->dataType === self::DATATYPE_CHARACTER && $this->tinfo1 > 0 ? $this->tinfo1 : 80;
    }

    public function iceColors(): bool
    {
        return (bool) ($this->flags & self::FLAG_ICE);
    }

    /** Serialize, including the EOF marker and comment block, for appending to art. */
    public function toBytes(): string
    {
        $field = static fn (string $value, int $size): string => str_pad(substr(Cp437::encode($value), 0, $size), $size, ' ');
        $out = "\x1A";

        if ($this->comments !== []) {
            $out .= 'COMNT';

            foreach (array_slice($this->comments, 0, 255) as $line) {
                $out .= str_pad(substr(Cp437::encode($line), 0, 64), 64, ' ');
            }
        }

        return $out . 'SAUCE00'
            . $field($this->title, 35) . $field($this->author, 20) . $field($this->group, 20)
            . str_pad(substr($this->date ?: date('Ymd'), 0, 8), 8, ' ')
            . pack('VCCvvvvCC', $this->fileSize, $this->dataType, $this->fileType, $this->tinfo1, $this->tinfo2, $this->tinfo3, $this->tinfo4, count($this->comments), $this->flags)
            . str_pad(substr($this->font, 0, 22), 22, "\0");
    }
}
