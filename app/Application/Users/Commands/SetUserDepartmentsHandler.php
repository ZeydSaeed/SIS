<?php

namespace App\Application\Users\Commands;

use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Contracts\IdempotencyStore;
use App\Application\Contracts\OutboxRepository;
use App\Application\Contracts\UnitOfWork;
use App\Application\Users\Contracts\AccountSecurityPort;
use App\Application\Users\Results\SetUserDepartmentsResult;
use App\Application\Users\Results\UsersResult;
use App\Domain\Users\Events\UserAccessChanged;
use App\Domain\Users\Repositories\UserAccountRepositoryInterface;

/**
 * Binds the selected accounts to departments of the school (PD-018), or frees them (none chosen). Every department must
 * be the school's; the accounts must be the school's.
 *
 * @implements CommandHandler<SetUserDepartmentsCommand>
 */
final class SetUserDepartmentsHandler implements CommandHandler
{
    private const COMMAND_NAME = 'SetUserDepartments';

    public const MAX_USERS = 500;

    public function __construct(
        private readonly UnitOfWork $unitOfWork,
        private readonly UserAccountRepositoryInterface $users,
        private readonly AccountSecurityPort $security,
        private readonly OutboxRepository $outbox,
        private readonly IdempotencyStore $idempotency,
    ) {}

    public function handle(Command $command): UsersResult
    {
        $key = trim((string) $command->idempotencyKey);
        if ($key === '') {
            return SetUserDepartmentsResult::failure('users.errors.idempotency_key_required');
        }
        $cached = $this->idempotency->find($key, self::COMMAND_NAME);
        if ($cached !== null) {
            return SetUserDepartmentsResult::replayed($cached['user_ids'] ?? []);
        }
        $ids = array_values(array_unique(array_map('intval', $command->userIds)));
        $departments = array_values(array_unique(array_map('intval', $command->departmentIds)));
        sort($departments);
        if ($ids === [] || count($ids) > self::MAX_USERS) {
            return SetUserDepartmentsResult::failure('users.errors.selection_invalid');
        }
        if (! $this->users->allInSchool($ids, $command->schoolId)) {
            return SetUserDepartmentsResult::failure('users.errors.not_found');
        }
        if ($this->users->departmentsInSchool($departments, $command->schoolId) !== $departments) {
            return SetUserDepartmentsResult::failure('users.errors.department_not_found');
        }

        $this->unitOfWork->transaction(function () use ($command, $ids, $departments, $key): void {
            foreach ($ids as $userId) {
                $this->users->replaceDepartments($userId, $command->schoolId, $departments);
            }
            $this->outbox->stage(new UserAccessChanged('departments', $ids, $command->actorId, new \DateTimeImmutable));
            $this->idempotency->store($key, self::COMMAND_NAME, ['user_ids' => $ids]);
        });
        $this->security->forgetAccess($ids);

        return SetUserDepartmentsResult::success($ids, [], false, count($ids));
    }
}
