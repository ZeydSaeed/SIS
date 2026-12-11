<?php

namespace App\Application\Users\Commands;

use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Contracts\IdempotencyStore;
use App\Application\Contracts\OutboxRepository;
use App\Application\Contracts\UnitOfWork;
use App\Application\Users\Results\SaveRoleResult;
use App\Application\Users\Results\UsersResult;
use App\Domain\Users\Events\UserAccessChanged;
use App\Domain\Users\Repositories\RoleRepositoryInterface;
use App\Domain\Users\Services\AdministratorGuard;

/**
 * Creates a role (its code made from a random suffix) or renames one; the administrator role keeps its name.
 *
 * @implements CommandHandler<SaveRoleCommand>
 */
final class SaveRoleHandler implements CommandHandler
{
    private const COMMAND_NAME = 'SaveRole';

    public function __construct(
        private readonly UnitOfWork $unitOfWork,
        private readonly RoleRepositoryInterface $roles,
        private readonly OutboxRepository $outbox,
        private readonly IdempotencyStore $idempotency,
    ) {}

    public function handle(Command $command): UsersResult
    {
        $key = trim((string) $command->idempotencyKey);
        if ($key === '') {
            return SaveRoleResult::failure('users.errors.idempotency_key_required');
        }
        $cached = $this->idempotency->find($key, self::COMMAND_NAME);
        if ($cached !== null) {
            return SaveRoleResult::success([(int) ($cached['role_id'] ?? 0)], [], true);
        }
        $name = trim($command->name);
        $description = trim((string) $command->description);
        if (mb_strlen($name) < 2 || mb_strlen($name) > 100 || mb_strlen($description) > 500) {
            return SaveRoleResult::failure('users.errors.role_name_invalid');
        }
        if ($command->roleId !== null) {
            $role = $this->roles->find($command->roleId);
            if ($role === null) {
                return SaveRoleResult::failure('users.errors.role_not_found');
            }
            if ($role['code'] === AdministratorGuard::ADMIN_ROLE) {
                return SaveRoleResult::failure('users.errors.admin_role_fixed');
            }
        }
        if ($this->roles->nameTaken($name, $command->roleId)) {
            return SaveRoleResult::failure('users.errors.role_name_taken');
        }
        $copy = [];
        if ($command->roleId === null && $command->copyFromRoleId !== null) {
            if ($this->roles->find($command->copyFromRoleId) === null) {
                return SaveRoleResult::failure('users.errors.role_not_found');
            }
            $copy = $this->roles->permissionCodes($command->copyFromRoleId);
        }

        $roleId = $this->unitOfWork->transaction(function () use ($command, $name, $description, $copy, $key): int {
            if ($command->roleId === null) {
                $roleId = $this->roles->create('custom_'.bin2hex(random_bytes(5)), $name, $description === '' ? null : $description);
                if ($copy !== []) {
                    $this->roles->replacePermissions($roleId, $copy);
                }
            } else {
                $roleId = $command->roleId;
                $this->roles->update($roleId, $name, $description === '' ? null : $description);
            }
            $this->outbox->stage(new UserAccessChanged('role', [$roleId], $command->actorId, new \DateTimeImmutable));
            $this->idempotency->store($key, self::COMMAND_NAME, ['role_id' => $roleId]);

            return $roleId;
        });

        return SaveRoleResult::success([$roleId]);
    }
}
