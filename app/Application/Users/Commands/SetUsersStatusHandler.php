<?php

namespace App\Application\Users\Commands;

use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Users\Contracts\AccountSecurityPort;
use App\Application\Users\Results\SetUsersStatusResult;
use App\Application\Users\Results\UsersResult;
use App\Application\Users\Support\UsersWriter;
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
        private readonly UsersWriter $writer,
        private readonly UserAccountRepositoryInterface $users,
        private readonly AccountSecurityPort $security,
    ) {}

    public function handle(Command $command): UsersResult
    {
        if (($replay = $this->writer->replay($command->idempotencyKey, self::COMMAND_NAME, SetUsersStatusResult::class)) !== null) {
            return $replay;
        }
        $status = UserStatus::tryFrom($command->status);
        $ids = UsersWriter::ids($command->userIds);
        $error = ($status === null || $ids === [] || count($ids) > self::MAX_USERS ? 'users.errors.selection_invalid' : null)
            ?? ($this->users->allInSchool($ids, $command->schoolId) ? null : 'users.errors.not_found')
            ?? ($status === UserStatus::Inactive
                ? AdministratorGuard::stopError($command->actorId, $ids, $this->users->activeAdminIds(AdministratorGuard::ADMIN_ROLE))
                : null);
        if ($error !== null) {
            return SetUsersStatusResult::failure($error);
        }

        $this->writer->write((string) $command->idempotencyKey, self::COMMAND_NAME, 'status', $command->actorId, function () use ($command, $ids, $status): array {
            $this->users->setStatus($ids, $status->value, $command->actorId);
            if ($status === UserStatus::Inactive) {
                // A stopped account is signed out at once.
                foreach ($ids as $id) {
                    $this->users->endSessions($id);
                }
            }

            return [null, $ids, ['user_ids' => $ids]];
        });
        $this->security->forgetAccess($ids);

        return SetUsersStatusResult::success($ids);
    }
}
