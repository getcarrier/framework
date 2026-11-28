<?php

declare(strict_types=1);

namespace Carrier\Session;

use Amp\Cancellation;
use Amp\DeferredCancellation;
use Carrier\Auth\User;
use Carrier\Config\BbsConfig;
use Carrier\Config\SecurityLevel;
use Carrier\Events\UserLoggedIn;
use Carrier\Terminal\ColorMode;
use Carrier\Terminal\Encoding;
use Carrier\Terminal\Terminal;
use Carrier\Theme\Theme;
use Carrier\Transport\Connection;
use DateTimeImmutable;

use function Tempest\EventBus\event;

/**
 * One caller on one node, from connect to hang-up.
 */
final class Session
{
    public ?User $user = null;

    /** What the caller is doing, shown in Who's Online. */
    public string $activity = 'Logging in';

    /** Scratch space for modules (current message area, last search ...). */
    public array $data = [];

    public readonly float $connectedAt;

    public ?float $loggedInAt = null;

    /** Set when the caller is kicked or the system is going down. */
    public ?string $disconnectReason = null;

    /** @var list<NodeMessage> */
    private array $inbox = [];

    private DeferredCancellation $interrupt;

    /** Whether this caller accepts pages and teleconference invites. */
    public bool $available = true;

    public BbsConfig $config {
        get => $this->nodes->config;
    }

    public function __construct(
        public readonly int $node,
        public readonly Terminal $terminal,
        public readonly Connection $connection,
        public readonly NodeManager $nodes,
    ) {
        $this->connectedAt = microtime(true);
        $this->interrupt = new DeferredCancellation();
    }

    public function isLoggedIn(): bool
    {
        return $this->user !== null;
    }

    /** The logged-in user; modules behind a login check can rely on it. */
    public function user(): User
    {
        return $this->user ?? throw new \LogicException('No user is logged in on node ' . $this->node);
    }

    public function login(User $user): void
    {
        $this->user = $user;
        $this->loggedInAt = microtime(true);
        $this->activity = 'Main menu';

        $this->data['last_login_at'] = $user->lastLoginAt;
        $user->calls++;
        $user->lastLoginAt = new DateTimeImmutable();

        if ($user->minutesDate !== date('Y-m-d')) {
            $user->minutesDate = date('Y-m-d');
            $user->minutesToday = 0;
        }

        $user->save();
        $this->applyPreferences();

        event(new UserLoggedIn($this));
    }

    /** Apply the user's saved terminal preferences (encoding override, baud emulation, theme). */
    public function applyPreferences(): void
    {
        $user = $this->user;

        if ($user === null) {
            return;
        }

        $encoding = $user->setting('encoding', 'auto');

        if ($encoding !== 'auto' && $encoding !== null) {
            $this->terminal->info->encoding = Encoding::from($encoding);
            $this->terminal->decoder->encoding = $this->terminal->info->encoding;
        }

        $this->terminal->info->colorMode = ColorMode::tryFrom((string) $user->setting('colors', 'auto'));
        $this->terminal->baud = (int) $user->setting('baud', 0);
        $this->terminal->passwordChar = $this->theme()->get('password_char', '*');
        $this->terminal->pausePrompt = $this->theme()->get('pause', $this->terminal->pausePrompt);
    }

    /** Record time online against the user's daily allowance. */
    public function recordTime(): void
    {
        if ($this->user === null || $this->loggedInAt === null) {
            return;
        }

        $minutes = (int) ceil((microtime(true) - $this->loggedInAt) / 60);

        if ($this->user->minutesDate !== date('Y-m-d')) {
            $this->user->minutesDate = date('Y-m-d');
            $this->user->minutesToday = 0;
        }

        $this->user->minutesToday += $minutes;
        $this->loggedInAt = microtime(true);
        $this->user->save();
    }

    /** Minutes left today, or null for unlimited (daily allowance of 0). */
    public function minutesLeft(): ?int
    {
        if ($this->user === null) {
            return null;
        }

        $allowance = $this->level()->minutes;

        if ($allowance <= 0) {
            return null;
        }

        $thisCall = $this->loggedInAt !== null ? (int) floor((microtime(true) - $this->loggedInAt) / 60) : 0;

        return max(0, $allowance - $this->user->minutesUsedToday() - $thisCall);
    }

    public function level(): SecurityLevel
    {
        return $this->config->level($this->user?->securityLevel ?? 0);
    }

    public function isSysop(): bool
    {
        return $this->user !== null && $this->user->securityLevel >= $this->config->sysopLevel;
    }

    public function minutesOnline(): int
    {
        return (int) floor((microtime(true) - $this->connectedAt) / 60);
    }

    /** Evaluate an access condition string against this caller. */
    public function can(?string $acs): bool
    {
        return $acs === null || $acs === '' || $this->nodes->acs->check($acs, $this);
    }

    public function theme(): Theme
    {
        return $this->nodes->themes->for($this);
    }

    public function handle(): string
    {
        return $this->user?->handle ?? 'Guest';
    }

    // ------------------------------------------------------ node messaging

    /** Deliver a node message. Interrupts the caller's current key wait if it is interruptible. */
    public function notify(NodeMessage $message): void
    {
        $this->inbox[] = $message;
        $this->interrupt->cancel();
    }

    public function hasMessages(): bool
    {
        return $this->inbox !== [];
    }

    /** @return list<NodeMessage> */
    public function takeMessages(): array
    {
        $messages = $this->inbox;
        $this->inbox = [];
        $this->interrupt = new DeferredCancellation();

        return $messages;
    }

    /** A cancellation that fires when a node message arrives. */
    public function interruption(): Cancellation
    {
        if ($this->inbox !== []) {
            $this->interrupt->cancel();
        }

        return $this->interrupt->getCancellation();
    }

    /** Kick the caller off. */
    public function disconnect(string $reason = 'Disconnected'): void
    {
        $this->disconnectReason = $reason;
        $this->connection->close();
    }
}
