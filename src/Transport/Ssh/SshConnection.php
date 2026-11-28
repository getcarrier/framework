<?php

declare(strict_types=1);

namespace Carrier\Transport\Ssh;

use Amp\ByteStream\StreamException;
use Amp\DeferredFuture;
use Amp\Socket\Socket;
use Amp\TimeoutCancellation;
use Carrier\Auth\Authenticator;
use Carrier\Config\ServersConfig;
use Carrier\Log\Logger;
use Carrier\Transport\BufferedConnection;
use Carrier\Transport\Connection;
use Carrier\Transport\ConnectionLimiter;
use Carrier\Transport\Credentials;
use Carrier\Transport\InputBuffer;
use Revolt\EventLoop;

use function Amp\async;
use function Tempest\Container\get;

/**
 * A server-side SSH-2 connection (RFC 4253/4252/4254) carrying one interactive shell channel.
 *
 * Supports curve25519-sha256 and diffie-hellman-group14-sha256 key exchange, ssh-ed25519
 * and rsa-sha2 host keys, AES-GCM and AES-CTR+HMAC, password and keyboard-interactive
 * authentication against the BBS user database, and OpenSSH strict KEX (Terrapin).
 */
final class SshConnection extends BufferedConnection
{
    private const string VERSION = 'SSH-2.0-Carrier_BBS';

    private const int MSG_DISCONNECT = 1, MSG_IGNORE = 2, MSG_UNIMPLEMENTED = 3, MSG_DEBUG = 4;
    private const int MSG_SERVICE_REQUEST = 5, MSG_SERVICE_ACCEPT = 6;
    private const int MSG_KEXINIT = 20, MSG_NEWKEYS = 21, MSG_KEX_INIT = 30, MSG_KEX_REPLY = 31;
    private const int MSG_USERAUTH_REQUEST = 50, MSG_USERAUTH_FAILURE = 51, MSG_USERAUTH_SUCCESS = 52, MSG_USERAUTH_BANNER = 53;
    private const int MSG_USERAUTH_INFO_REQUEST = 60, MSG_USERAUTH_INFO_RESPONSE = 61;
    private const int MSG_GLOBAL_REQUEST = 80, MSG_REQUEST_FAILURE = 82;
    private const int MSG_CHANNEL_OPEN = 90, MSG_CHANNEL_OPEN_CONFIRMATION = 91, MSG_CHANNEL_OPEN_FAILURE = 92;
    private const int MSG_CHANNEL_WINDOW_ADJUST = 93, MSG_CHANNEL_DATA = 94, MSG_CHANNEL_EOF = 96, MSG_CHANNEL_CLOSE = 97;
    private const int MSG_CHANNEL_REQUEST = 98, MSG_CHANNEL_SUCCESS = 99, MSG_CHANNEL_FAILURE = 100;

    private const array KEX = ['curve25519-sha256', 'curve25519-sha256@libssh.org', 'diffie-hellman-group14-sha256'];

    private const string GROUP14_PRIME = 'FFFFFFFFFFFFFFFFC90FDAA22168C234C4C6628B80DC1CD129024E088A67CC74'
        . '020BBEA63B139B22514A08798E3404DDEF9519B3CD3A431B302B0A6DF25F1437'
        . '4FE1356D6D51C245E485B576625E7EC6F44C42E9A637ED6B0BFF5CB6F406B7ED'
        . 'EE386BFB5A899FA5AE9F24117C4B1FE649286651ECE45B3DC2007CB8A163BF05'
        . '98DA48361C55D39A69163FA8FD24CF5F83655D23DCA3AD961C62F356208552BB'
        . '9ED529077096966D670C354E4ABC9804F1746C08CA18217C32905E462E36CE3B'
        . 'E39E772C180E86039B2783A2EC07A28FB5C55DF06F4C52C9DE2BCBF695581718'
        . '3995497CEA956AE515D2261898FA051015728E5A8AACAA68FFFFFFFFFFFFFFFF';

    /** The channel window we grant: callers send keystrokes, so it matches the input buffer's capacity. */
    private const int WINDOW = InputBuffer::CAPACITY;

    private const int MAX_PACKET = 32768;

    private string $readBuffer = '';

    private PacketCipher $inbound;

    private PacketCipher $outbound;

    private int $sendSequence = 0;

    private int $receiveSequence = 0;

    private string $clientVersion = '';

    private string $serverKexInit = '';

    private string $clientKexInit = '';

    private ?string $sessionId = null;

    /** @var array<string, string> negotiated algorithms */
    private array $algorithms = [];

    private bool $strictKex = false;

    private bool $firstKex = true;

    private ?PacketCipher $pendingInbound = null;

    private ?DeferredFuture $kexDone = null;

    private bool $authenticated = false;

    private bool $bannerSent = false;

    private int $authFailures = 0;

    private ?string $kbdUser = null;

    private ?int $peerChannel = null;

    private int $remoteWindow = 0;

    private int $remoteMaxPacket = self::MAX_PACKET;

    private int $localConsumed = 0;

    /** Bytes the client may still send on the session channel before we grant more. */
    private int $localWindow = 0;

    private bool $pending = true;

    private ?DeferredFuture $windowOpened = null;

    private bool $shellStarted = false;

    private bool $closed = false;

    /** @param \Closure(Connection): void $handler */
    public function __construct(
        private readonly Socket $socket,
        private readonly HostKeys $hostKeys,
        private readonly \Closure $handler,
        private readonly Logger $logger,
        private readonly ServersConfig $config,
        private readonly ?ConnectionLimiter $limiter = null,
        ?string $remoteAddress = null,
        string $leftover = '',
    ) {
        parent::__construct($remoteAddress ?? $socket->getRemoteAddress()->toString());
        $this->readBuffer = $leftover;
        $this->input->onConsumed($this->consumed(...));
        $this->inbound = PacketCipher::none();
        $this->outbound = PacketCipher::none();
        $this->info->type = 'ssh';
    }

    public function protocol(): string
    {
        return 'ssh';
    }

    public function isSecure(): bool
    {
        return true;
    }

    /** Run the transport until the client disconnects. */
    public function run(): void
    {
        // A client gets a fixed time to finish the handshake and authenticate, like OpenSSH's LoginGraceTime.
        $grace = EventLoop::delay($this->config->sshLoginGrace, function (): void {
            if (! $this->authenticated && ! $this->closed) {
                $this->logger->info('ssh {address}: did not authenticate in time', ['address' => $this->remoteAddress]);
                $this->closed = true;
                $this->socket->close();
            }
        });

        try {
            $this->socket->write(self::VERSION . "\r\n");
            $this->clientVersion = $this->readVersion();
            $this->sendKexInit();

            while (! $this->closed) {
                $payload = $this->readPacket();

                if ($payload === null) {
                    break;
                }

                $this->dispatch($payload);
            }
        } catch (SshException $e) {
            $this->logger->info('ssh {address}: {error}', ['address' => $this->remoteAddress, 'error' => $e->getMessage()]);
            $this->disconnect(2, $e->getMessage());
        } catch (StreamException) {
            // client went away
        } finally {
            EventLoop::cancel($grace);
            $this->releasePending();
            $this->closed = true;
            $this->input->close();
            $this->windowOpened?->complete();
            $this->kexDone?->complete();
            $this->socket->close();
        }
    }

    // ---------------------------------------------------- Connection (shell)

    public function write(string $bytes): void
    {
        while ($bytes !== '' && ! $this->closed && $this->peerChannel !== null) {
            while ($this->remoteWindow <= 0 && ! $this->closed) {
                $this->windowOpened = new DeferredFuture();
                $this->windowOpened->getFuture()->await();
            }

            $size = min(strlen($bytes), $this->remoteWindow, $this->remoteMaxPacket - 64);
            $this->send(Wire::byte(self::MSG_CHANNEL_DATA) . Wire::uint32($this->peerChannel) . Wire::string(substr($bytes, 0, $size)));
            $this->remoteWindow -= $size;
            $bytes = substr($bytes, $size);
        }
    }

    public function close(): void
    {
        if ($this->closed) {
            return;
        }

        if ($this->peerChannel !== null) {
            $this->send(Wire::byte(self::MSG_CHANNEL_REQUEST) . Wire::uint32($this->peerChannel) . Wire::string('exit-status') . Wire::bool(false) . Wire::uint32(0));
            $this->send(Wire::byte(self::MSG_CHANNEL_EOF) . Wire::uint32($this->peerChannel));
            $this->send(Wire::byte(self::MSG_CHANNEL_CLOSE) . Wire::uint32($this->peerChannel));
        }

        $this->disconnect(11, 'Thanks for calling');
    }

    public function isClosed(): bool
    {
        return $this->closed;
    }

    // ------------------------------------------------------------ transport

    private function readVersion(): string
    {
        $timeout = new TimeoutCancellation(30);

        while (true) {
            while (($pos = strpos($this->readBuffer, "\n")) === false) {
                $chunk = $this->socket->read($timeout);

                if ($chunk === null || strlen($this->readBuffer) > 8192) {
                    throw new SshException('No SSH version received');
                }

                $this->readBuffer .= $chunk;
            }

            $line = rtrim(substr($this->readBuffer, 0, $pos), "\r");
            $this->readBuffer = substr($this->readBuffer, $pos + 1);

            if (str_starts_with($line, 'SSH-')) {
                if (! str_starts_with($line, 'SSH-2.0-') && ! str_starts_with($line, 'SSH-1.99-')) {
                    throw new SshException('Unsupported protocol version');
                }

                return $line;
            }
        }
    }

    private function fill(int $bytes): bool
    {
        while (strlen($this->readBuffer) < $bytes) {
            $chunk = $this->socket->read();

            if ($chunk === null) {
                return false;
            }

            $this->readBuffer .= $chunk;
        }

        return true;
    }

    private function readPacket(): ?string
    {
        $cipher = $this->inbound;

        if (! $this->fill($cipher->headerSize())) {
            return null;
        }

        $length = $cipher->packetLength(substr($this->readBuffer, 0, $cipher->headerSize()), $header);

        if ($length < 5 || $length > 256 * 1024) {
            throw new SshException('Bad packet length');
        }

        $total = $cipher->wireLength($length);

        if (! $this->fill($total)) {
            return null;
        }

        $wire = substr($this->readBuffer, 0, $total);
        $this->readBuffer = substr($this->readBuffer, $total);
        $payload = $cipher->open($wire, (string) $header, $this->receiveSequence);
        $this->receiveSequence = ($this->receiveSequence + 1) & 0xFFFFFFFF;

        return $payload;
    }

    private function send(string $payload): void
    {
        if ($this->socket->isClosed()) {
            return;
        }

        // While a key exchange is under way only transport-layer messages may go out.
        while ($this->kexDone !== null && ord($payload[0]) >= 50 && ! $this->closed) {
            $this->kexDone->getFuture()->await();
        }

        $wire = $this->outbound->seal($payload, $this->sendSequence);
        $this->sendSequence = ($this->sendSequence + 1) & 0xFFFFFFFF;

        try {
            $this->socket->write($wire);
        } catch (StreamException) {
            $this->closed = true;
            $this->input->close();
        }
    }

    private function disconnect(int $reason, string $description): void
    {
        if (! $this->socket->isClosed()) {
            try {
                $this->send(Wire::byte(self::MSG_DISCONNECT) . Wire::uint32($reason) . Wire::string($description) . Wire::string(''));
            } catch (\Throwable) {
            }
        }

        $this->closed = true;
        $this->input->close();
        $this->windowOpened?->complete();
        $this->socket->close();
    }

    private function dispatch(string $payload): void
    {
        $type = ord($payload[0]);
        $message = new Wire(substr($payload, 1));

        if ($this->firstKex && $this->sessionId === null && ! in_array($type, [self::MSG_KEXINIT, self::MSG_KEX_INIT, self::MSG_NEWKEYS], true)) {
            if ($this->strictKex || $type >= 50) {
                throw new SshException("Unexpected message {$type} during key exchange");
            }
        }

        $channelMessage = in_array($type, [
            self::MSG_CHANNEL_WINDOW_ADJUST,
            self::MSG_CHANNEL_DATA,
            self::MSG_CHANNEL_EOF,
            self::MSG_CHANNEL_CLOSE,
            self::MSG_CHANNEL_REQUEST,
        ], true);

        if ($channelMessage && (! $this->authenticated || $this->peerChannel === null)) {
            throw new SshException("Channel message {$type} without an open session channel");
        }

        match ($type) {
            self::MSG_KEXINIT => $this->onKexInit($payload),
            self::MSG_KEX_INIT => $this->onKexExchange($message),
            self::MSG_NEWKEYS => $this->onNewKeys(),
            self::MSG_SERVICE_REQUEST => $this->onServiceRequest($message),
            self::MSG_USERAUTH_REQUEST => $this->onUserAuth($message),
            self::MSG_USERAUTH_INFO_RESPONSE => $this->onInfoResponse($message),
            self::MSG_GLOBAL_REQUEST => $this->onGlobalRequest($message),
            self::MSG_CHANNEL_OPEN => $this->onChannelOpen($message),
            self::MSG_CHANNEL_REQUEST => $this->onChannelRequest($message),
            self::MSG_CHANNEL_DATA => $this->onChannelData($message),
            self::MSG_CHANNEL_WINDOW_ADJUST => $this->onWindowAdjust($message),
            self::MSG_CHANNEL_EOF, self::MSG_CHANNEL_CLOSE => $this->onChannelClose(),
            self::MSG_DISCONNECT => $this->closed = true,
            self::MSG_IGNORE, self::MSG_DEBUG, self::MSG_UNIMPLEMENTED => null,
            default => $this->send(Wire::byte(self::MSG_UNIMPLEMENTED) . Wire::uint32(($this->receiveSequence - 1) & 0xFFFFFFFF)),
        };
    }

    // --------------------------------------------------------- key exchange

    private function sendKexInit(): void
    {
        $this->kexDone ??= new DeferredFuture();
        $ciphers = array_keys(PacketCipher::CIPHERS);
        $macs = array_keys(PacketCipher::MACS);
        $kex = [...self::KEX, ...($this->firstKex ? ['kex-strict-s-v00@openssh.com'] : [])];

        $this->serverKexInit = Wire::byte(self::MSG_KEXINIT) . random_bytes(16)
            . Wire::nameList($kex) . Wire::nameList($this->hostKeys->algorithms())
            . Wire::nameList($ciphers) . Wire::nameList($ciphers)
            . Wire::nameList($macs) . Wire::nameList($macs)
            . Wire::nameList(['none']) . Wire::nameList(['none'])
            . Wire::nameList([]) . Wire::nameList([])
            . Wire::bool(false) . Wire::uint32(0);

        $this->send($this->serverKexInit);
    }

    private function onKexInit(string $payload): void
    {
        if ($this->kexDone === null) {
            $this->sendKexInit(); // client-initiated re-key
        }

        $this->clientKexInit = $payload;
        $message = new Wire(substr($payload, 17));
        $kex = $message->readNameList();
        $hostKey = $message->readNameList();
        $encC2s = $message->readNameList();
        $encS2c = $message->readNameList();
        $macC2s = $message->readNameList();
        $macS2c = $message->readNameList();

        if ($this->firstKex && in_array('kex-strict-c-v00@openssh.com', $kex, true)) {
            $this->strictKex = true;

            if ($this->receiveSequence !== 1) {
                throw new SshException('Strict KEX violated: KEXINIT was not the first packet');
            }
        }

        $this->algorithms = [
            'kex' => $this->choose($kex, self::KEX, 'key exchange'),
            'hostkey' => $this->choose($hostKey, $this->hostKeys->algorithms(), 'host key'),
            'enc_c2s' => $this->choose($encC2s, array_keys(PacketCipher::CIPHERS), 'cipher'),
            'enc_s2c' => $this->choose($encS2c, array_keys(PacketCipher::CIPHERS), 'cipher'),
        ];
        $this->algorithms['mac_c2s'] = str_contains($this->algorithms['enc_c2s'], 'gcm') ? '' : $this->choose($macC2s, array_keys(PacketCipher::MACS), 'MAC');
        $this->algorithms['mac_s2c'] = str_contains($this->algorithms['enc_s2c'], 'gcm') ? '' : $this->choose($macS2c, array_keys(PacketCipher::MACS), 'MAC');
    }

    /**
     * @param list<string> $client
     * @param list<string> $server
     */
    private function choose(array $client, array $server, string $what): string
    {
        foreach ($client as $name) {
            if (in_array($name, $server, true)) {
                return $name;
            }
        }

        throw new SshException("No common {$what} algorithm");
    }

    private function onKexExchange(Wire $message): void
    {
        $kex = $this->algorithms['kex'] ?? throw new SshException('KEX data before KEXINIT');
        $hostKeyBlob = $this->hostKeys->publicBlob($this->algorithms['hostkey']);

        if (str_starts_with($kex, 'curve25519')) {
            $clientPublic = $message->readString();

            if (strlen($clientPublic) !== 32) {
                throw new SshException('Bad curve25519 public key');
            }

            $secret = random_bytes(32);
            $serverPublic = sodium_crypto_scalarmult_base($secret);
            $shared = sodium_crypto_scalarmult($secret, $clientPublic);

            if ($shared === str_repeat("\0", 32)) {
                throw new SshException('Degenerate curve25519 shared secret');
            }

            $k = Wire::mpint($shared);
            $exchange = Wire::string($clientPublic) . Wire::string($serverPublic);
            $replyMiddle = Wire::string($serverPublic);
        } else {
            $p = gmp_init(self::GROUP14_PRIME, 16);
            $e = $message->readMpint();

            if (gmp_cmp($e, 1) <= 0 || gmp_cmp($e, gmp_sub($p, 1)) >= 0) {
                throw new SshException('Bad DH public value');
            }

            $y = gmp_import(random_bytes(64), 1, GMP_MSW_FIRST | GMP_BIG_ENDIAN);
            $f = gmp_powm(2, $y, $p);
            $k = Wire::mpintFromGmp(gmp_powm($e, $y, $p));
            $exchange = Wire::mpintFromGmp($e) . Wire::mpintFromGmp($f);
            $replyMiddle = Wire::mpintFromGmp($f);
        }

        $h = hash('sha256',
            Wire::string($this->clientVersion) . Wire::string(self::VERSION)
            . Wire::string($this->clientKexInit) . Wire::string($this->serverKexInit)
            . Wire::string($hostKeyBlob) . $exchange . $k,
            true,
        );
        $this->sessionId ??= $h;

        $signature = $this->hostKeys->sign($this->algorithms['hostkey'], $h);
        $this->send(Wire::byte(self::MSG_KEX_REPLY) . Wire::string($hostKeyBlob) . $replyMiddle . Wire::string($signature));

        $derive = function (string $letter, int $length) use ($k, $h): string {
            $key = hash('sha256', $k . $h . $letter . $this->sessionId, true);

            while (strlen($key) < $length) {
                $key .= hash('sha256', $k . $h . $key, true);
            }

            return substr($key, 0, $length);
        };

        $outbound = PacketCipher::create($this->algorithms['enc_s2c'], $this->algorithms['mac_s2c'] ?: null, $derive, 'B', 'D', 'F');
        $this->pendingInbound = PacketCipher::create($this->algorithms['enc_c2s'], $this->algorithms['mac_c2s'] ?: null, $derive, 'A', 'C', 'E');

        $this->send(Wire::byte(self::MSG_NEWKEYS));
        $this->outbound = $outbound;

        if ($this->strictKex) {
            $this->sendSequence = 0;
        }
    }

    private function onNewKeys(): void
    {
        $this->inbound = $this->pendingInbound ?? throw new SshException('NEWKEYS before key exchange');
        $this->pendingInbound = null;

        if ($this->strictKex) {
            $this->receiveSequence = 0;
        }

        $this->firstKex = false;
        $done = $this->kexDone;
        $this->kexDone = null;
        $done?->complete();
    }

    // -------------------------------------------------------- authentication

    private function onServiceRequest(Wire $message): void
    {
        $service = $message->readString();

        if ($service !== 'ssh-userauth') {
            throw new SshException("Service {$service} not available");
        }

        $this->send(Wire::byte(self::MSG_SERVICE_ACCEPT) . Wire::string($service));
    }

    private function onUserAuth(Wire $message): void
    {
        if ($this->authenticated) {
            return;
        }

        $user = $message->readString();
        $message->readString(); // service: ssh-connection
        $method = $message->readString();

        if (! $this->bannerSent && $this->config->sshBanner !== '') {
            $this->bannerSent = true;
            $this->send(Wire::byte(self::MSG_USERAUTH_BANNER) . Wire::string(str_replace("\n", "\r\n", $this->config->sshBanner) . "\r\n") . Wire::string(''));
        }

        if ($this->isGuest($user) && in_array($method, ['none', 'password', 'keyboard-interactive'], true)) {
            $this->succeed(null);

            return;
        }

        if ($method === 'password') {
            $message->readBool();
            $this->verify($user, $message->readString());

            return;
        }

        if ($method === 'keyboard-interactive') {
            $this->kbdUser = $user;
            $this->send(Wire::byte(self::MSG_USERAUTH_INFO_REQUEST)
                . Wire::string('Login') . Wire::string('Log in with your BBS handle, or connect as "new" to apply.')
                . Wire::string('') . Wire::uint32(1) . Wire::string('Password: ') . Wire::bool(false));

            return;
        }

        $this->fail();
    }

    private function onInfoResponse(Wire $message): void
    {
        $count = $message->readUint32();
        $password = $count > 0 ? $message->readString() : '';

        if ($this->kbdUser === null) {
            $this->fail();

            return;
        }

        $this->verify($this->kbdUser, $password);
    }

    private function verify(string $user, #[\SensitiveParameter] string $password): void
    {
        $account = get(Authenticator::class)->attempt($user, $password, $this->remoteAddress);

        if ($account === null) {
            $this->logger->info('ssh {address}: failed login for {user}', ['address' => $this->remoteAddress, 'user' => $user]);
            $this->fail();

            return;
        }

        $this->succeed(new Credentials($account->handle, null, verified: true));
    }

    private function succeed(?Credentials $credentials): void
    {
        $this->authenticated = true;
        $this->releasePending();
        $this->credentials = $credentials;
        $this->send(Wire::byte(self::MSG_USERAUTH_SUCCESS));
    }

    private function fail(): void
    {
        if (++$this->authFailures > 6) {
            throw new SshException('Too many authentication failures');
        }

        $this->send(Wire::byte(self::MSG_USERAUTH_FAILURE) . Wire::nameList(['password', 'keyboard-interactive']) . Wire::bool(false));
    }

    private function isGuest(string $user): bool
    {
        return in_array(strtolower($user), array_map(strtolower(...), $this->config->sshGuestUsers), true);
    }

    // ------------------------------------------------------------- channels

    private function onGlobalRequest(Wire $message): void
    {
        $message->readString();

        if ($message->readBool()) {
            $this->send(Wire::byte(self::MSG_REQUEST_FAILURE));
        }
    }

    private function onChannelOpen(Wire $message): void
    {
        $type = $message->readString();
        $sender = $message->readUint32();
        $window = $message->readUint32();
        $maxPacket = $message->readUint32();

        if (! $this->authenticated || $type !== 'session' || $this->peerChannel !== null) {
            $this->send(Wire::byte(self::MSG_CHANNEL_OPEN_FAILURE) . Wire::uint32($sender) . Wire::uint32(1) . Wire::string('Only one session channel is allowed') . Wire::string(''));

            return;
        }

        $this->peerChannel = $sender;
        $this->localWindow = self::WINDOW;
        $this->remoteWindow = $window;
        $this->remoteMaxPacket = max(1024, min($maxPacket, self::MAX_PACKET));
        $this->send(Wire::byte(self::MSG_CHANNEL_OPEN_CONFIRMATION) . Wire::uint32($sender) . Wire::uint32(0) . Wire::uint32(self::WINDOW) . Wire::uint32(self::MAX_PACKET));
    }

    private function onChannelRequest(Wire $message): void
    {
        $message->readUint32();
        $type = $message->readString();
        $wantReply = $message->readBool();
        $ok = true;

        switch ($type) {
            case 'pty-req':
                $term = $message->readString();
                $cols = $message->readUint32();
                $rows = $message->readUint32();
                $this->info->type = strtolower($term ?: 'ssh');
                $this->info->resize($cols ?: 80, $rows ?: 24);
                break;
            case 'window-change':
                $this->info->resize($message->readUint32(), $message->readUint32());
                $wantReply = false;
                break;
            case 'shell':
                if ($this->shellStarted) {
                    $ok = false;
                    break;
                }

                $this->shellStarted = true;
                async(function (): void {
                    try {
                        ($this->handler)($this);
                    } catch (\Throwable $e) {
                        $this->logger->error('ssh session failed: {error}', ['error' => $e, 'exception' => $e]);
                    } finally {
                        $this->close();
                    }
                })->ignore();
                break;
            case 'env':
                if ($message->readString() === 'COLORTERM') {
                    $this->info->colorTerm = $message->readString();
                }
                break;
            default:
                $ok = false; // exec, subsystem, x11 ... not on a BBS
        }

        if ($wantReply && $this->peerChannel !== null) {
            $this->send(Wire::byte($ok ? self::MSG_CHANNEL_SUCCESS : self::MSG_CHANNEL_FAILURE) . Wire::uint32($this->peerChannel));
        }
    }

    private function onChannelData(Wire $message): void
    {
        $message->readUint32();
        $data = $message->readString();

        if (strlen($data) > $this->localWindow) {
            throw new SshException('Client sent more than the channel window allows');
        }

        $this->localWindow -= strlen($data);
        $this->input->push($data);
    }

    /**
     * Window credit follows what the session has read, not what arrived, so a client that sends
     * faster than the board reads is held back by its own SSH window.
     */
    private function consumed(int $bytes): void
    {
        $this->localConsumed += $bytes;

        if ($this->localConsumed >= self::WINDOW / 2 && $this->peerChannel !== null && ! $this->closed) {
            $this->localWindow += $this->localConsumed;
            $this->send(Wire::byte(self::MSG_CHANNEL_WINDOW_ADJUST) . Wire::uint32($this->peerChannel) . Wire::uint32($this->localConsumed));
            $this->localConsumed = 0;
        }
    }

    private function releasePending(): void
    {
        if ($this->pending) {
            $this->pending = false;
            $this->limiter?->releasePendingSsh();
        }
    }

    private function onWindowAdjust(Wire $message): void
    {
        $message->readUint32();
        $this->remoteWindow = min(0xFFFFFFFF, $this->remoteWindow + $message->readUint32());
        $opened = $this->windowOpened;
        $this->windowOpened = null;
        $opened?->complete();
    }

    private function onChannelClose(): void
    {
        $this->input->close();
    }
}
