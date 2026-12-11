<?php

namespace App\Application\Users\Commands;

use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Contracts\IdempotencyStore;
use App\Application\Contracts\OutboxRepository;
use App\Application\Contracts\UnitOfWork;
use App\Application\Users\Contracts\AccountSecurityPort;
use App\Application\Users\Results\SetUsersStatusResult;
use App\Application\Users\Results\UsersResult;
use App\Domain\Users\Events\UserAccessChanged;
use App\Domain\Users\Repositories\UserAccountRepositoryInterface;
use App\Domain\Users\Services\AdministratorGuard;
use App\Domain\Users\ValueObjects\UserStatus;

/**
 * Stops or activates accounts; a stopped account is signed out at once. Never one's own, never the last admin.
 *
 * @implements CommandHandler<SetUsersStatusCommand>
 */
final class SetUsersStatusHandler implements CommandHandler
{
    private const COMMAND_NAME = 'SetUsersStatus';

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
            return SetUsersStatusResult::failure('users.errors.idempotency_key_required');
        }
        $cached = $this->idempotency->find($key, self::COMMAND_NAME);
        if ($cached !== null) {
            return SetUsersStatusResult::replayed($cached['user_ids'] ?? []);
        }
        $status = UserStatus::tryFrom($command->status);
        $ids = array_values(array_unique(array_map('intval', $command->userIds)));
        if ($status === null || $ids === [] || count($ids) > self::MAX_USERS) {
            return SetUsersStatusResult::failure('users.errors.selection_invalid');
        }
        if (! $this->users->allInSchool($ids, $command->schoolId)) {
            return SetUsersStatusResult::failure('users.errors.not_found');
        }
        if ($status === UserStatus::Inactive
            && ($error = AdministratorGuard::stopError($command->actorId, $ids, $this->users->activeAdminIds(AdministratorGuard::ADMIN_ROLE))) !== null) {
            return SetUsersStatusResult::failure($error);
        }

        $this->unitOfWork->transaction(function () use ($command, $ids, $status, $key): void {
            $this->users->setStatus($ids, $status->value, $command->actorId);
            if ($status === UserStatus::Inactive) {
                foreach ($ids as $id) {
                    $this->users->endSessions($id);
                }
            }
            $this->outbox->stage(new UserAccessChanged('status', $ids, $command->actorId, new \DateTimeImmutable));
            $this->idempotency->store($key, self::COMMAND_NAME, ['user_ids' => $ids]);
        });
        $this->security->forgetAccess($ids);

        return SetUsersStatusResult::success($ids);
    }
}
