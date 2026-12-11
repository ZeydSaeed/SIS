<?php

namespace App\Application\Users\Support;

use App\Domain\Users\Repositories\RoleRepositoryInterface;
use App\Domain\Users\Repositories\UserAccountRepositoryInterface;
use App\Domain\Users\Services\AdministratorGuard;

/**
 * Giving and ending roles in a school, shared by «الأدوار» on the accounts list and by saving one account: which
 * roles may be given, the administrator role kept, and the changes written (a role held is not given twice; ending
 * sets yesterday as the last day, so the role stops at once).
 */
final class RoleAssignments
{
    public function __construct(
        private readonly RoleRepositoryInterface $roles,
        private readonly UserAccountRepositoryInterface $users,
    ) {}

    /** @param  list<int>  $roleIds  roles to give: each must exist and be active */
    public function unusableRoleError(array $roleIds): ?string
    {
        foreach ($roleIds as $roleId) {
            $role = $this->roles->find($roleId);
            if ($role === null || ! $role['is_active']) {
                return 'users.errors.role_not_found';
            }
        }

        return null;
    }

    /**
     * Ending roles never takes the administrator role from oneself nor from the last administrator.
     *
     * @param  list<int>  $userIds
     * @param  list<int>  $removeRoleIds
     */
    public function adminRemovalError(int $actorId, array $userIds, array $removeRoleIds): ?string
    {
        $adminRoleId = $this->roles->idByCode(AdministratorGuard::ADMIN_ROLE);
        if ($adminRoleId === null || ! in_array($adminRoleId, $removeRoleIds, true)) {
            return null;
        }
        $admins = $this->users->activeAdminIds(AdministratorGuard::ADMIN_ROLE);
        foreach ($userIds as $userId) {
            $error = AdministratorGuard::endAdminError($actorId, $userId, $admins);
            if ($error !== null) {
                return $error;
            }
            $admins = array_values(array_diff($admins, [$userId]));
        }

        return null;
    }

    /**
     * Writes the changes (inside the caller's transaction) and returns how many assignments changed.
     *
     * @param  list<int>  $userIds
     * @param  list<int>  $addRoleIds
     * @param  list<int>  $removeRoleIds
     */
    public function apply(int $schoolId, array $userIds, array $addRoleIds, array $removeRoleIds, int $actorId): int
    {
        $today = (new \DateTimeImmutable)->format('Y-m-d');
        $yesterday = (new \DateTimeImmutable('-1 day'))->format('Y-m-d');
        $changed = 0;
        foreach ($userIds as $userId) {
            $held = $this->roles->activeAssignments($userId, $schoolId);
            foreach (array_diff($addRoleIds, array_column($held, 'role_id')) as $roleId) {
                $this->roles->assign($userId, $roleId, $schoolId, $today, $actorId);
                $changed++;
            }
            foreach ($held as $assignment) {
                if (in_array($assignment['role_id'], $removeRoleIds, true)) {
                    $this->roles->end($assignment['id'], $yesterday, $actorId);
                    $changed++;
                }
            }
        }

        return $changed;
    }
}
