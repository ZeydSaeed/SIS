<?php

namespace App\Application\Users\Commands;

use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Contracts\IdempotencyStore;
use App\Application\Contracts\OutboxRepository;
use App\Application\Contracts\UnitOfWork;
use App\Application\Users\Contracts\AccountSecurityPort;
use App\Application\Users\Contracts\PermissionCatalogPort;
use App\Application\Users\Results\SetRolePermissionsResult;
use App\Application\Users\Results\UsersResult;
use App\Domain\Users\Events\UserAccessChanged;
use App\Domain\Users\Repositories\RoleRepositoryInterface;
use App\Domain\Users\Services\AdministratorGuard;

/**
 * Replaces a role's permissions. Unknown codes are refused; each fine permission brings its module's base. The
 * administrator role always keeps every permission (it is not edited). Its holders' caches are cleared at once.
 *
 * @implements CommandHandler<SetRolePermissionsCommand>
 */
final class SetRolePermissionsHandler implements CommandHandler
{
    private const COMMAND_NAME = 'SetRolePermissions';

    public function __construct(
        private readonly UnitOfWork $unitOfWork,
        private readonly RoleRepositoryInterface $roles,
        private readonly PermissionCatalogPort $catalog,
        private readonly AccountSecurityPort $security,
        private readonly OutboxRepository $outbox,
        private readonly IdempotencyStore $idempotency,
    ) {}

    public function handle(Command $command): UsersResult
    {
        $key = trim((string) $command->idempotencyKey);
        if ($key === '') {
            return SetRolePermissionsResult::failure('users.errors.idempotency_key_required');
        }
        $cached = $this->idempotency->find($key, self::COMMAND_NAME);
        if ($cached !== null) {
            return SetRolePermissionsResult::success([$command->roleId], [], true, (int) ($cached['count'] ?? 0));
        }
        $role = $this->roles->find($command->roleId);
        if ($role === null) {
            return SetRolePermissionsResult::failure('users.errors.role_not_found');
        }
        if ($role['code'] === AdministratorGuard::ADMIN_ROLE) {
            return SetRolePermissionsResult::failure('users.errors.admin_role_fixed');
        }
        $codes = array_values(array_unique(array_map('strval', $command->codes)));
        if (array_diff($codes, $this->catalog->codes()) !== []) {
            return SetRolePermissionsResult::failure('users.errors.permission_unknown');
        }
        $codes = $this->catalog->withBases($codes);

        $this->unitOfWork->transaction(function () use ($command, $codes, $key): void {
            $this->roles->replacePermissions($command->roleId, $codes);
            $this->outbox->stage(new UserAccessChanged('permissions', [$command->roleId], $command->actorId, new \DateTimeImmutable));
            $this->idempotency->store($key, self::COMMAND_NAME, ['count' => count($codes)]);
        });
        $this->security->forgetAccess($this->roles->usersOfRoles([$command->roleId]));

        return SetRolePermissionsResult::success([$command->roleId], [], false, count($codes));
    }
}
