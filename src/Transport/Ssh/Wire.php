<?php

declare(strict_types=1);

namespace Carrier\Transport\Ssh;

/**
 * SSH wire encodings (RFC 4251 §5) and a cursor for reading them.
 */
final class Wire
{
    private int $offset = 0;

    public function __construct(private readonly string $data)
    {
    }

    public static function string(string $value): string
    {
        return pack('N', strlen($value)) . $value;
    }

    public static function uint32(int $value): string
    {
        return pack('N', $value & 0xFFFFFFFF);
    }

    public static function byte(int $value): string
    {
        return chr($value);
    }

    public static function bool(bool $value): string
    {
        return $value ? "\x01" : "\x00";
    }

    /** @param list<string> $names */
    public static function nameList(array $names): string
    {
        return self::string(implode(',', $names));
    }

    /** A multiple-precision integer from unsigned big-endian bytes. */
    public static function mpint(string $bytes): string
    {
        $bytes = ltrim($bytes, "\0");

        if ($bytes !== '' && (ord($bytes[0]) & 0x80)) {
            $bytes = "\0" . $bytes;
        }

        return self::string($bytes);
    }

    public static function mpintFromGmp(\GMP $number): string
    {
        return self::mpint(gmp_export($number, 1, GMP_MSW_FIRST | GMP_BIG_ENDIAN));
    }

    public function readByte(): int
    {
        $this->need(1);

        return ord($this->data[$this->offset++]);
    }

    public function readBool(): bool
    {
        return $this->readByte() !== 0;
    }

    public function readUint32(): int
    {
        $this->need(4);
        $value = unpack('N', $this->data, $this->offset)[1];
        $this->offset += 4;

        return $value;
    }

    public function readString(): string
    {
        $length = $this->readUint32();
        $this->need($length);
        $value = substr($this->data, $this->offset, $length);
        $this->offset += $length;

        return $value;
    }

    /** @return list<string> */
    public function readNameList(): array
    {
        $value = $this->readString();

        return $value === '' ? [] : explode(',', $value);
    }

    public function readMpint(): \GMP
    {
        $bytes = $this->readString();

        return $bytes === '' ? gmp_init(0) : gmp_import($bytes, 1, GMP_MSW_FIRST | GMP_BIG_ENDIAN);
    }

    public function remaining(): string
    {
        return substr($this->data, $this->offset);
    }

    private function need(int $bytes): void
    {
        if ($this->offset + $bytes > strlen($this->data)) {
            throw new SshException('Truncated SSH message');
        }
    }
}
