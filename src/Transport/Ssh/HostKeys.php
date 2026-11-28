<?php

declare(strict_types=1);

namespace Carrier\Transport\Ssh;

/**
 * The server's host keys: ssh-ed25519 (sodium) and RSA (openssl) for older clients.
 */
final class HostKeys
{
    private function __construct(
        private readonly ?string $ed25519Secret,
        private readonly ?string $ed25519Public,
        private readonly ?\OpenSSLAsymmetricKey $rsa,
    ) {
    }

    public static function generate(string $dir): void
    {
        is_dir($dir) || mkdir($dir, 0o700, true);

        $pair = sodium_crypto_sign_keypair();
        file_put_contents("{$dir}/ssh_host_ed25519", base64_encode(sodium_crypto_sign_secretkey($pair)));
        chmod("{$dir}/ssh_host_ed25519", 0o600);

        $rsa = openssl_pkey_new(['private_key_bits' => 3072, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);

        if ($rsa !== false && openssl_pkey_export($rsa, $pem)) {
            file_put_contents("{$dir}/ssh_host_rsa.pem", $pem);
            chmod("{$dir}/ssh_host_rsa.pem", 0o600);
        }
    }

    /** Load the keys, generating them on first use. */
    public static function load(string $dir): self
    {
        if (! is_file("{$dir}/ssh_host_ed25519")) {
            self::generate($dir);
        }

        $secret = base64_decode((string) file_get_contents("{$dir}/ssh_host_ed25519"), true) ?: null;
        $rsa = is_file("{$dir}/ssh_host_rsa.pem") ? (openssl_pkey_get_private((string) file_get_contents("{$dir}/ssh_host_rsa.pem")) ?: null) : null;

        return new self($secret, $secret !== null ? sodium_crypto_sign_publickey_from_secretkey($secret) : null, $rsa);
    }

    /** @return list<string> host key algorithms we can sign with, best first */
    public function algorithms(): array
    {
        return array_values(array_filter([
            $this->ed25519Secret !== null ? 'ssh-ed25519' : null,
            $this->rsa !== null ? 'rsa-sha2-512' : null,
            $this->rsa !== null ? 'rsa-sha2-256' : null,
        ]));
    }

    /** The public key blob (K_S) for a host key algorithm. */
    public function publicBlob(string $algorithm): string
    {
        if ($algorithm === 'ssh-ed25519') {
            return Wire::string('ssh-ed25519') . Wire::string((string) $this->ed25519Public);
        }

        $details = openssl_pkey_get_details($this->rsa ?? throw new SshException('No RSA host key'));

        return Wire::string('ssh-rsa') . Wire::mpint($details['rsa']['e']) . Wire::mpint($details['rsa']['n']);
    }

    /** Sign the exchange hash, returning the SSH signature blob. */
    public function sign(string $algorithm, string $data): string
    {
        if ($algorithm === 'ssh-ed25519') {
            return Wire::string('ssh-ed25519') . Wire::string(sodium_crypto_sign_detached($data, (string) $this->ed25519Secret));
        }

        $hash = $algorithm === 'rsa-sha2-512' ? OPENSSL_ALGO_SHA512 : OPENSSL_ALGO_SHA256;

        if (! openssl_sign($data, $signature, $this->rsa ?? throw new SshException('No RSA host key'), $hash)) {
            throw new SshException('RSA signing failed');
        }

        return Wire::string($algorithm) . Wire::string($signature);
    }

    /** @return array<string, string> OpenSSH-style SHA256 fingerprints */
    public function fingerprints(): array
    {
        $prints = [];

        foreach (['ssh-ed25519' => 'ED25519', 'rsa-sha2-256' => 'RSA'] as $algorithm => $label) {
            if (in_array($algorithm, $this->algorithms(), true)) {
                $prints[$label] = 'SHA256:' . rtrim(base64_encode(hash('sha256', $this->publicBlob($algorithm), true)), '=');
            }
        }

        return $prints;
    }
}
