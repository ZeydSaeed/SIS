<?php

namespace App\Domain\Users\Services;

/**
 * The system must always keep one active account that can manage users (the system administrator role), and no
 * one can lock themselves out: an administrator does not stop their own account or end their own administrator role.
 */
final class AdministratorGuard
{
    public const ADMIN_ROLE = 'system_admin';

    /**
     * @param  list<int>  $userIds  the accounts to stop
     * @param  list<int>  $activeAdminIds  every active account holding the administrator role today
     */
    public static function stopError(int $actorId, array $userIds, array $activeAdminIds): ?string
    {
        if (in_array($actorId, $userIds, true)) {
            return 'users.errors.self_stop';
        }

        return array_diff($activeAdminIds, $userIds) === [] && $activeAdminIds !== [] ? 'users.errors.last_admin' : null;
    }

    /**
     * Ending the administrator role of a user.
     *
     * @param  list<int>  $activeAdminIds
     */
    public static function endAdminError(int $actorId, int $userId, array $activeAdminIds): ?string
    {
        if ($actorId === $userId) {
            return 'users.errors.self_admin';
        }

        return array_values(array_diff($activeAdminIds, [$userId])) === [] ? 'users.errors.last_admin' : null;
    }
}
