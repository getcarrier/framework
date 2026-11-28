<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Caller;
use App\Models\FileEntry;
use App\Models\Mail;
use App\Models\Message;
use App\Models\Oneliner;
use App\Modules\AreaSelect;
use App\Modules\FileAreaSelect;
use Carrier\Acs\AccessCheck;
use Carrier\Art\DisplayCode;
use Carrier\Auth\User;
use Carrier\Session\Session;
use Tempest\Database\Direction;

/**
 * Display codes and access checks this board adds to the framework's. Each works in art
 * (%NM), strings (|NM) and, for access checks, ACS strings (NM1 = has new mail).
 */
final class BoardCodes
{
    #[DisplayCode('NM')]
    public function newMail(Session $session): int
    {
        return $session->user !== null ? Mail::unreadFor($session->user->key()) : 0;
    }

    #[DisplayCode('TC')]
    public function totalCalls(): int
    {
        return Caller::count()->execute();
    }

    #[DisplayCode('TU')]
    public function totalUsers(): int
    {
        return User::count()->execute();
    }

    #[DisplayCode('TM')]
    public function totalMessages(): int
    {
        return Message::count()->execute();
    }

    #[DisplayCode('LC')]
    public function lastCaller(): string
    {
        $call = Caller::select()->orderBy('loggedInAt', Direction::DESC)->first();

        return $call !== null ? (User::get($call->userId)?->handle ?? 'nobody') : 'nobody yet';
    }

    #[DisplayCode('RR')]
    public function randomOneliner(): string
    {
        return Oneliner::select()->orderByRaw('random()')->first()?->text ?? 'Be the first to leave a oneliner!';
    }

    #[DisplayCode('MA')]
    public function messageArea(Session $session): ?string
    {
        return $session->isLoggedIn() ? AreaSelect::current($session)?->name : null;
    }

    #[DisplayCode('FA')]
    public function fileArea(Session $session): ?string
    {
        return $session->isLoggedIn() ? FileAreaSelect::current($session)?->name : null;
    }

    #[DisplayCode('TF')]
    public function totalFiles(): int
    {
        return FileEntry::count()->where('approved = ?', true)->execute();
    }

    #[AccessCheck('NM')]
    public function hasMail(Session $session, ?int $number): bool
    {
        return $this->newMail($session) >= max(1, (int) $number);
    }
}
