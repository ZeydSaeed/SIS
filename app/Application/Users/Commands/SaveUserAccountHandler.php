<?php

namespace App\Application\Users\Commands;

use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Contracts\IdempotencyStore;
use App\Application\Contracts\OutboxRepository;
use App\Application\Contracts\UnitOfWork;
use App\Application\Users\Contracts\AccountSecurityPort;
use App\Application\Users\Results\SaveUserAccountResult;
use App\Application\Users\Results\UsersResult;
use App\Domain\Users\Events\UserAccessChanged;
use App\Domain\Users\Repositories\RoleRepositoryInterface;
use App\Domain\Users\Repositories\UserAccountRepositoryInterface;
use App\Domain\Users\Services\AccountRules;
use App\Domain\Users\ValueObjects\UserStatus;

/**
 * Creates or edits an account. Every field is checked before anything is written; all or nothing.
 *
 * @implements CommandHandler<SaveUserAccountCommand>
 */
final class SaveUserAccountHandler implements CommandHandler
{
    private const COMMAND_NAME = 'SaveUserAccount';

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
            return SaveUserAccountResult::failure('users.errors.idempotency_key_required');
        }
        $cached = $this->idempotency->find($key, self::COMMAND_NAME);
        if ($cached !== null) {
            return SaveUserAccountResult::success([(int) ($cached['user_id'] ?? 0)], [], true);
        }

        $creating = $command->userId === null;
        if (! $creating && ($this->users->find((int) $command->userId) === null || ! $this->users->allInSchool([(int) $command->userId], $command->schoolId))) {
            return SaveUserAccountResult::failure('users.errors.not_found');
        }
        $name = trim($command->name);
        $username = AccountRules::normalizeUsername($command->username);
        $email = AccountRules::normalizeEmail($command->email);
        $phone = AccountRules::normalizePhone($command->phone);
        $staffCode = AccountRules::normalizeStaffCode($command->staffCode);
        $error = AccountRules::nameError($name)
            ?? AccountRules::usernameError($username)
            ?? AccountRules::emailError($email)
            ?? AccountRules::phoneError($phone)
            ?? AccountRules::staffCodeError($staffCode)
            ?? ($creating || $command->password !== null ? AccountRules::passwordError((string) $command->password) : null);
        if ($error !== null) {
            return SaveUserAccountResult::failure($error);
        }
        foreach (['username' => $username, 'email' => $email, 'staff_code' => $staffCode] as $field => $value) {
            if ($value !== null && $this->users->isTaken($field, $value, $command->userId)) {
                return SaveUserAccountResult::failure('users.errors.'.$field.'_taken');
            }
        }
        if ($command->teacherId !== null && ($teacherError = $this->users->teacherLinkError($command->teacherId, (int) $command->userId, $command->schoolId)) !== null) {
            return SaveUserAccountResult::failure($teacherError);
        }
        $roleIds = array_values(array_unique(array_map('intval', $command->roleIds)));
        foreach ($roleIds as $roleId) {
            $role = $this->roles->find($roleId);
            if ($role === null || ! $role['is_active']) {
                return SaveUserAccountResult::failure('users.errors.role_not_found');
            }
        }

        $now = (new \DateTimeImmutable)->format('Y-m-d H:i:s');
        $fields = [
            'name' => $name,
            'username' => $username,
            'email' => $email,
            'phone' => $phone,
            'staff_code' => $staffCode,
            'updated_by' => $command->actorId,
            'updated_at' => $now,
        ];
        $userId = $this->unitOfWork->transaction(function () use ($command, $creating, $fields, $roleIds, $now, $key): int {
            if ($creating) {
                $userId = $this->users->create($fields + [
                    'password' => $this->security->hash((string) $command->password),
                    'must_change_password' => $command->mustChangePassword,
                    'status' => UserStatus::Active->value,
                    'created_at' => $now,
                ]);
            } else {
                $userId = (int) $command->userId;
                $this->users->update($userId, $fields);
                if ($command->password !== null) {
                    $this->users->setPassword($userId, $this->security->hash($command->password), $command->mustChangePassword, $command->actorId);
                }
            }
            $this->users->linkTeacher($userId, $command->teacherId);
            $today = substr($now, 0, 10);
            foreach ($roleIds as $roleId) {
                $this->roles->assign($userId, $roleId, $command->schoolId, $today, $command->actorId);
            }
            $this->outbox->stage(new UserAccessChanged($creating ? 'created' : 'updated', [$userId], $command->actorId, new \DateTimeImmutable));
            $this->idempotency->store($key, self::COMMAND_NAME, ['user_id' => $userId]);

            return $userId;
        });
        $this->security->forgetAccess([$userId]);

        return SaveUserAccountResult::success([$userId]);
    }
}
