<?php

namespace App\Application\Users\Commands;

use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Users\Results\CreateTeacherAccountsResult;
use App\Application\Users\Results\UsersResult;
use App\Application\Users\Support\TeacherAccounts;
use App\Application\Users\Support\UsersWriter;
use App\Domain\Users\Repositories\RoleRepositoryInterface;
use App\Domain\Users\Repositories\UserAccountRepositoryInterface;

/**
 * Creates the teachers' accounts in one transaction (a few hundred at most — the school's teachers; no queue needed).
 * A teacher whose code is already someone's username or staff code is skipped and counted, never overwritten.
 * The passwords are random and never shown: the administrator activates an account and resets its password.
 *
 * @implements CommandHandler<CreateTeacherAccountsCommand>
 */
final class CreateTeacherAccountsHandler implements CommandHandler
{
    private const COMMAND_NAME = 'CreateTeacherAccounts';

    public const TEACHER_ROLE = 'teacher';

    public const MAX_TEACHERS = 1000;

    public function __construct(
        private readonly UsersWriter $writer,
        private readonly UserAccountRepositoryInterface $users,
        private readonly RoleRepositoryInterface $roles,
        private readonly TeacherAccounts $accounts,
    ) {}

    public function handle(Command $command): UsersResult
    {
        if (($replay = $this->writer->replay($command->idempotencyKey, self::COMMAND_NAME, CreateTeacherAccountsResult::class)) !== null) {
            return $replay;
        }
        $roleId = $this->roles->idByCode(self::TEACHER_ROLE);
        if ($roleId === null) {
            return CreateTeacherAccountsResult::failure('users.errors.role_not_found');
        }
        if ($command->teacherIds !== null && ($command->teacherIds === [] || count($command->teacherIds) > self::MAX_TEACHERS)) {
            return CreateTeacherAccountsResult::failure('users.errors.selection_invalid');
        }
        $teachers = $this->users->teachersWithoutAccount($command->schoolId, $command->teacherIds);
        if ($teachers === []) {
            return CreateTeacherAccountsResult::failure('users.errors.no_teachers_without_account');
        }

        $created = $this->writer->write((string) $command->idempotencyKey, self::COMMAND_NAME, 'teacher_accounts', $command->actorId, function () use ($command, $teachers, $roleId): array {
            $created = $this->accounts->create($command->schoolId, $teachers, $roleId, $command->actorId);

            return [$created, $created, ['user_ids' => $created]];
        });

        return CreateTeacherAccountsResult::success($created, [], false, count($created));
    }
}
