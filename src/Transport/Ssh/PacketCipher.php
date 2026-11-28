<?php

declare(strict_types=1);

namespace Carrier\Transport\Ssh;

/**
 * Encryption + integrity for one direction of the binary packet protocol (RFC 4253 §6).
 *
 *   none                     plaintext, 8-byte blocks
 *   aes128/256-gcm@openssh.com   AEAD; the length field stays clear and is authenticated
 *   aes128/192/256-ctr + hmac-sha2-256/512, hmac-sha1
 */
final class PacketCipher
{
    public const array CIPHERS = [
        'aes256-gcm@openssh.com' => ['aes-256-gcm', 32, 12],
        'aes128-gcm@openssh.com' => ['aes-128-gcm', 16, 12],
        'aes256-ctr' => ['aes-256-ctr', 32, 16],
        'aes192-ctr' => ['aes-192-ctr', 24, 16],
        'aes128-ctr' => ['aes-128-ctr', 16, 16],
    ];

    public const array MACS = [
        'hmac-sha2-256' => ['sha256', 32],
        'hmac-sha2-512' => ['sha512', 64],
        'hmac-sha1' => ['sha1', 20],
    ];

    private string $iv;

    private function __construct(
        public readonly string $name,
        private readonly ?string $openssl,
        private readonly string $key,
        string $iv,
        private readonly ?string $macAlgo,
        private readonly string $macKey,
        public readonly int $macLength,
    ) {
        $this->iv = $iv;
    }

    public static function none(): self
    {
        return new self('none', null, '', '', null, '', 0);
    }

    /**
     * @param \Closure(string $letter, int $length): string $derive key derivation for a letter A-F
     */
    public static function create(string $cipher, ?string $mac, \Closure $derive, string $ivLetter, string $keyLetter, string $macLetter): self
    {
        [$openssl, $keyLength, $ivLength] = self::CIPHERS[$cipher] ?? throw new SshException("Unsupported cipher {$cipher}");

        if (str_contains($openssl, 'gcm')) {
            return new self($cipher, $openssl, $derive($keyLetter, $keyLength), $derive($ivLetter, $ivLength), null, '', 16);
        }

        [$macAlgo, $macLength] = self::MACS[$mac ?? ''] ?? throw new SshException("Unsupported MAC {$mac}");

        return new self($cipher, $openssl, $derive($keyLetter, $keyLength), $derive($ivLetter, $ivLength), $macAlgo, $derive($macLetter, $macLength), $macLength);
    }

    public function isAead(): bool
    {
        return $this->openssl !== null && str_contains($this->openssl, 'gcm');
    }

    public function blockSize(): int
    {
        return $this->openssl === null ? 8 : 16;
    }

    /** Bytes needed before the packet length is known. */
    public function headerSize(): int
    {
        return $this->openssl === null || $this->isAead() ? 4 : 16;
    }

    /** Build the wire form of a packet: length, padding length, payload, padding, MAC/tag. */
    public function seal(string $payload, int $sequence): string
    {
        $block = $this->blockSize();
        $lengthCovered = $this->isAead() ? 1 + strlen($payload) : 5 + strlen($payload);
        $padding = $block - ($lengthCovered % $block);

        if ($padding < 4) {
            $padding += $block;
        }

        $packetLength = 1 + strlen($payload) + $padding;
        $plain = pack('N', $packetLength) . chr($padding) . $payload . random_bytes($padding);

        if ($this->openssl === null) {
            return $plain;
        }

        if ($this->isAead()) {
            $aad = substr($plain, 0, 4);
            $cipherText = openssl_encrypt(substr($plain, 4), $this->openssl, $this->key, OPENSSL_RAW_DATA, $this->iv, $tag, $aad, 16);
            $this->incrementGcmIv();

            return $aad . $cipherText . $tag;
        }

        $mac = hash_hmac((string) $this->macAlgo, pack('N', $sequence) . $plain, $this->macKey, true);

        return $this->ctr($plain) . $mac;
    }

    /** Decrypt the first header bytes and return the packet length. */
    public function packetLength(string $header, ?string &$decryptedHeader): int
    {
        $decryptedHeader = ($this->openssl === null || $this->isAead()) ? $header : $this->ctr($header);

        return unpack('N', $decryptedHeader)[1];
    }

    /**
     * Total bytes on the wire for a packet whose length field says $packetLength.
     */
    public function wireLength(int $packetLength): int
    {
        return 4 + $packetLength + $this->macLength;
    }

    /**
     * Open a full packet (as read from the wire) and return its payload.
     *
     * @param string $decryptedHeader what packetLength() produced for the first header bytes
     */
    public function open(string $wire, string $decryptedHeader, int $sequence): string
    {
        $packetLength = unpack('N', $decryptedHeader)[1];

        if ($this->openssl === null) {
            $plain = $wire;
        } elseif ($this->isAead()) {
            $plainBody = openssl_decrypt(substr($wire, 4, $packetLength), $this->openssl, $this->key, OPENSSL_RAW_DATA, $this->iv, substr($wire, 4 + $packetLength, 16), substr($wire, 0, 4));

            if ($plainBody === false) {
                throw new SshException('Packet authentication failed');
            }

            $this->incrementGcmIv();
            $plain = substr($wire, 0, 4) . $plainBody;
        } else {
            $headerSize = strlen($decryptedHeader);
            $plain = $decryptedHeader . $this->ctr(substr($wire, $headerSize, 4 + $packetLength - $headerSize));
            $expected = hash_hmac((string) $this->macAlgo, pack('N', $sequence) . $plain, $this->macKey, true);

            if (! hash_equals($expected, substr($wire, 4 + $packetLength, $this->macLength))) {
                throw new SshException('MAC verification failed');
            }
        }

        $padding = ord($plain[4]);

        return substr($plain, 5, $packetLength - $padding - 1);
    }

    /** AES-CTR keystream continues across calls: the counter advances by the blocks used. */
    private function ctr(string $data): string
    {
        $out = openssl_encrypt($data, (string) $this->openssl, $this->key, OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING, $this->iv);
        $blocks = intdiv(strlen($data) + 15, 16);
        $counter = gmp_add(gmp_import($this->iv, 1, GMP_MSW_FIRST | GMP_BIG_ENDIAN), $blocks);
        $counter = gmp_mod($counter, gmp_pow(2, 128));
        $this->iv = str_pad(gmp_export($counter, 1, GMP_MSW_FIRST | GMP_BIG_ENDIAN), 16, "\0", STR_PAD_LEFT);

        return (string) $out;
    }

    /** GCM nonce: 4 fixed bytes, then a 64-bit invocation counter incremented per packet. */
    private function incrementGcmIv(): void
    {
        $fixed = substr($this->iv, 0, 4);
        $counter = unpack('J', substr($this->iv, 4))[1];
        $this->iv = $fixed . pack('J', $counter === PHP_INT_MAX ? PHP_INT_MIN : $counter + 1);
    }
}
