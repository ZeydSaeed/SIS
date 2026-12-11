<?php

namespace App\Application\Users\Commands;

use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Contracts\IdempotencyStore;
use App\Application\Contracts\OutboxRepository;
use App\Application\Contracts\UnitOfWork;
use App\Application\Users\Contracts\AccountSecurityPort;
use App\Application\Users\Results\SetUserRolesResult;
use App\Application\Users\Results\UsersResult;
use App\Domain\Users\Events\UserAccessChanged;
use App\Domain\Users\Repositories\RoleRepositoryInterface;
use App\Domain\Users\Repositories\UserAccountRepositoryInterface;
use App\Domain\Users\Services\AdministratorGuard;

/**
 * Gives and ends roles in the school. A role already held is not given twice; ending sets yesterday as the last day,
 * so the role stops at once. The administrator role is never taken from oneself nor from the last administrator.
 *
 * @implements CommandHandler<SetUserRolesCommand>
 */
final class SetUserRolesHandler implements CommandHandler
{
    private const COMMAND_NAME = 'SetUserRoles';

    public const MAX_USERS = 500;

    public function __construct(
        private readonly UnitOfWork $unitOfWork,
        private readonly UserAccountRepositoryInterface $users,
        private readonly RoleRepositoryInterface $roles,
        private readonly AccountSecurityPort $security,
        private readonly OutboxRepository $outbox,
        private readonly IdempotencyStore $idempotency,
    ) {}

    public function handle(Command $command): UsersResult
    {
        $key = trim((string) $command->idempotencyKey);
        if ($key === '') {
            return SetUserRolesResult::failure('users.errors.idempotency_key_required');
        }
        $cached = $this->idempotency->find($key, self::COMMAND_NAME);
        if ($cached !== null) {
            return SetUserRolesResult::replayed($cached['user_ids'] ?? []);
        }
        $ids = array_values(array_unique(array_map('intval', $command->userIds)));
        $add = array_values(array_unique(array_map('intval', $command->addRoleIds)));
        $remove = array_values(array_diff(array_unique(array_map('intval', $command->removeRoleIds)), $add));
        if ($ids === [] || count($ids) > self::MAX_USERS || ($add === [] && $remove === [])) {
            return SetUserRolesResult::failure('users.errors.selection_invalid');
        }
        if (! $this->users->allInSchool($ids, $command->schoolId)) {
            return SetUserRolesResult::failure('users.errors.not_found');
        }
        foreach ($add as $roleId) {
            $role = $this->roles->find($roleId);
            if ($role === null || ! $role['is_active']) {
                return SetUserRolesResult::failure('users.errors.role_not_found');
            }
        }
        $adminRoleId = $this->roles->idByCode(AdministratorGuard::ADMIN_ROLE);
        if ($adminRoleId !== null && in_array($adminRoleId, $remove, true)) {
            $admins = $this->users->activeAdminIds(AdministratorGuard::ADMIN_ROLE);
            foreach ($ids as $userId) {
                if (($error = AdministratorGuard::endAdminError($command->actorId, $userId, $admins)) !== null) {
                    return SetUserRolesResult::failure($error);
                }
                $admins = array_values(array_diff($admins, [$userId]));
            }
        }

        $today = (new \DateTimeImmutable)->format('Y-m-d');
        $yesterday = (new \DateTimeImmutable('-1 day'))->format('Y-m-d');
        $changed = 0;
        $this->unitOfWork->transaction(function () use ($command, $ids, $add, $remove, $today, $yesterday, $key, &$changed): void {
            foreach ($ids as $userId) {
                $held = $this->roles->activeAssignments($userId, $command->schoolId);
                $heldRoles = array_column($held, 'role_id');
                foreach ($add as $roleId) {
                    if (! in_array($roleId, $heldRoles, true)) {
                        $this->roles->assign($userId, $roleId, $command->schoolId, $today, $command->actorId);
                        $changed++;
                    }
                }
                foreach ($held as $assignment) {
                    if (in_array($assignment['role_id'], $remove, true)) {
                        $this->roles->end($assignment['id'], $yesterday, $command->actorId);
                        $changed++;
                    }
                }
            }
            $this->outbox->stage(new UserAccessChanged('roles', $ids, $command->actorId, new \DateTimeImmutable));
            $this->idempotency->store($key, self::COMMAND_NAME, ['user_ids' => $ids]);
        });
        $this->security->forgetAccess($ids);

        return SetUserRolesResult::success($ids, [], false, $changed);
    }
}
