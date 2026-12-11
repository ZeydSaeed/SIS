<?php

namespace App\Application\Users\Commands;

use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Contracts\IdempotencyStore;
use App\Application\Contracts\OutboxRepository;
use App\Application\Contracts\UnitOfWork;
use App\Application\Users\Contracts\AccountSecurityPort;
use App\Application\Users\Results\CreateTeacherAccountsResult;
use App\Application\Users\Results\UsersResult;
use App\Application\Users\Support\TemporaryPassword;
use App\Domain\Users\Events\UserAccessChanged;
use App\Domain\Users\Repositories\RoleRepositoryInterface;
use App\Domain\Users\Repositories\UserAccountRepositoryInterface;
use App\Domain\Users\Services\AccountRules;
use App\Domain\Users\ValueObjects\UserStatus;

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
            return CreateTeacherAccountsResult::failure('users.errors.idempotency_key_required');
        }
        $cached = $this->idempotency->find($key, self::COMMAND_NAME);
        if ($cached !== null) {
            return CreateTeacherAccountsResult::replayed($cached['user_ids'] ?? []);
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

        $now = (new \DateTimeImmutable)->format('Y-m-d H:i:s');
        $created = [];
        // One random, never-shown password for the batch: no one can sign in with it (the accounts start inactive and
        // the administrator sets a password when activating one) — and one hash keeps the request short.
        $unusable = $this->security->hash(TemporaryPassword::make(32));
        $this->unitOfWork->transaction(function () use ($command, $teachers, $roleId, $now, $key, $unusable, &$created): void {
            foreach ($teachers as $teacher) {
                $username = AccountRules::normalizeUsername($teacher['code']);
                $staffCode = AccountRules::normalizeStaffCode($teacher['code']);
                if (AccountRules::usernameError($username) !== null
                    || $this->users->isTaken('username', $username, null)
                    || ($staffCode !== null && $this->users->isTaken('staff_code', $staffCode, null))) {
                    continue;
                }
                $userId = $this->users->create([
                    'name' => $teacher['name'],
                    'username' => $username,
                    'email' => null,
                    'phone' => null,
                    'staff_code' => $staffCode,
                    'password' => $unusable,
                    'must_change_password' => true,
                    'status' => UserStatus::Inactive->value,
                    'updated_by' => $command->actorId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $this->users->linkTeacher($userId, $teacher['id']);
                $this->roles->assign($userId, $roleId, $command->schoolId, substr($now, 0, 10), $command->actorId);
                $created[] = $userId;
            }
            $this->outbox->stage(new UserAccessChanged('teacher_accounts', $created, $command->actorId, new \DateTimeImmutable));
            $this->idempotency->store($key, self::COMMAND_NAME, ['user_ids' => $created]);
        });

        return CreateTeacherAccountsResult::success($created, [], false, count($created));
    }
}
