<?php

declare(strict_types=1);

namespace Carrier\Console\Commands;

use Carrier\Auth\User;
use Carrier\Config\BbsConfig;
use Tempest\Console\ConsoleArgument;
use Tempest\Console\ConsoleCommand;
use Tempest\Console\ExitCode;
use Tempest\Console\HasConsole;

final class UserCommand
{
    use HasConsole;

    public function __construct(private readonly BbsConfig $config)
    {
    }

    #[ConsoleCommand('user:list', description: 'List accounts')]
    public function list(): void
    {
        foreach (User::select()->orderBy('id')->all() as $user) {
            $this->writeln(sprintf(
                '%4d  %-24s %3d  %-12s %5d calls  last on %s',
                $user->key(),
                $user->handle,
                $user->securityLevel,
                $this->config->level($user->securityLevel)->name,
                $user->calls,
                $user->lastLoginAt?->format('Y-m-d H:i') ?? 'never',
            ));
        }
    }

    #[ConsoleCommand('user:create', description: 'Create an account')]
    public function create(
        string $handle,
        #[ConsoleArgument(description: 'Give the account the sysop level')] bool $sysop = false,
        ?int $level = null,
        ?string $password = null,
    ): ExitCode {
        if (User::findByHandle($handle) !== null) {
            $this->error("{$handle} already exists.");

            return ExitCode::ERROR;
        }

        $level = $sysop ? $this->config->sysopLevel : ($level ?? $this->config->newUserLevel);
        $user = User::register($handle, $password ?? $this->askPassword(), $level, $sysop ? ['users', 'sysops'] : ['users']);
        $this->success("Created {$user->handle} (#{$user->key()}, level {$level}).");

        return ExitCode::SUCCESS;
    }

    #[ConsoleCommand('user:password', description: 'Set an account password')]
    public function password(string $handle, ?string $password = null): ExitCode
    {
        $user = $this->find($handle);

        if ($user === null) {
            return ExitCode::ERROR;
        }
        $user->setPassword($password ?? $this->askPassword());
        $user->save();
        $this->success("Password changed for {$user->handle}.");

        return ExitCode::SUCCESS;
    }

    #[ConsoleCommand('user:level', description: 'Set an account security level')]
    public function level(string $handle, int $level): ExitCode
    {
        $user = $this->find($handle);

        if ($user === null) {
            return ExitCode::ERROR;
        }
        $user->securityLevel = max(0, min(255, $level));
        $user->save();
        $this->success("{$user->handle} is now level {$user->securityLevel}.");

        return ExitCode::SUCCESS;
    }

    #[ConsoleCommand('user:delete', description: 'Delete an account')]
    public function delete(string $handle): ExitCode
    {
        $user = $this->find($handle);

        if ($user === null) {
            return ExitCode::ERROR;
        }

        if ($this->confirm("Delete {$user->handle}?")) {
            $user->delete();
            $this->success('Deleted.');
        }

        return ExitCode::SUCCESS;
    }

    private function find(string $handle): ?User
    {
        $user = User::findByHandle($handle);

        if ($user === null) {
            $this->error("No user named {$handle}.");
        }

        return $user;
    }

    private function askPassword(): string
    {
        $password = (string) $this->console->password('Password');

        if (strlen($password) < 4) {
            throw new \InvalidArgumentException('Password must be at least 4 characters.');
        }

        return $password;
    }
}
