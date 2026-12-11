<?php

namespace App\Application\Users\Commands;

use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Contracts\IdempotencyStore;
use App\Application\Contracts\OutboxRepository;
use App\Application\Contracts\UnitOfWork;
use App\Application\Users\Contracts\AccountSecurityPort;
use App\Application\Users\Results\SetRolesStatusResult;
use App\Application\Users\Results\UsersResult;
use App\Domain\Users\Events\UserAccessChanged;
use App\Domain\Users\Repositories\RoleRepositoryInterface;
use App\Domain\Users\Services\AdministratorGuard;

/**
 * Stops or activates roles; the administrator role is never stopped. Its holders' caches are cleared.
 *
 * @implements CommandHandler<SetRolesStatusCommand>
 */
final class SetRolesStatusHandler implements CommandHandler
{
    private const COMMAND_NAME = 'SetRolesStatus';

    public function __construct(
        private readonly UnitOfWork $unitOfWork,
        private readonly RoleRepositoryInterface $roles,
        private readonly AccountSecurityPort $security,
        private readonly OutboxRepository $outbox,
        private readonly IdempotencyStore $idempotency,
    ) {}

    public function handle(Command $command): UsersResult
    {
        $key = trim((string) $command->idempotencyKey);
        if ($key === '') {
            return SetRolesStatusResult::failure('users.errors.idempotency_key_required');
        }
        $cached = $this->idempotency->find($key, self::COMMAND_NAME);
        if ($cached !== null) {
            return SetRolesStatusResult::replayed($cached['role_ids'] ?? []);
        }
        $ids = array_values(array_unique(array_map('intval', $command->roleIds)));
        if ($ids === [] || count($ids) > 200) {
            return SetRolesStatusResult::failure('users.errors.selection_invalid');
        }
        foreach ($ids as $roleId) {
            $role = $this->roles->find($roleId);
            if ($role === null) {
                return SetRolesStatusResult::failure('users.errors.role_not_found');
            }
            if (! $command->active && $role['code'] === AdministratorGuard::ADMIN_ROLE) {
                return SetRolesStatusResult::failure('users.errors.admin_role_fixed');
            }
        }

        $this->unitOfWork->transaction(function () use ($command, $ids, $key): void {
            $this->roles->setActive($ids, $command->active);
            $this->outbox->stage(new UserAccessChanged('role', $ids, $command->actorId, new \DateTimeImmutable));
            $this->idempotency->store($key, self::COMMAND_NAME, ['role_ids' => $ids]);
        });
        $this->security->forgetAccess($this->roles->usersOfRoles($ids));

        return SetRolesStatusResult::success($ids);
    }
}
