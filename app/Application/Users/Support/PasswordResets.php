<?php

namespace App\Application\Users\Support;

use App\Application\Users\Contracts\AccountSecurityPort;
use App\Domain\Users\Repositories\UserAccountRepositoryInterface;

/**
 * Writes new passwords (inside the caller's transaction): the given one, or a temporary one per account. Every account
 * except the actor's own is signed out. The temporary passwords are returned once and never stored in clear.
 */
final class PasswordResets
{
    public function __construct(
        private readonly UserAccountRepositoryInterface $users,
        private readonly AccountSecurityPort $security,
    ) {}

    /**
     * @param  list<int>  $userIds
     * @return list<array{name: string, username: string, password: string}> the temporary passwords (none for a given one)
     */
    public function reset(array $userIds, ?string $password, bool $mustChange, int $actorId): array
    {
        $secrets = [];
        foreach ($userIds as $id) {
            $account = $this->users->find($id);
            if ($account === null) {
                continue;
            }
            $value = $password ?? TemporaryPassword::make();
            $this->users->setPassword($id, $this->security->hash($value), $mustChange, $actorId);
            if ($id !== $actorId) {
                $this->users->endSessions($id);
            }
            if ($password === null) {
                $secrets[] = ['name' => $account['name'], 'username' => (string) ($account['username'] ?? $account['email'] ?? ''), 'password' => $value];
            }
        }

        return $secrets;
    }
}
