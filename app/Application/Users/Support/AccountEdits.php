<?php

namespace App\Application\Users\Support;

use App\Application\Users\Commands\SaveUserAccountCommand;
use App\Application\Users\Contracts\AccountSecurityPort;
use App\Domain\Users\Repositories\RoleRepositoryInterface;
use App\Domain\Users\Repositories\UserAccountRepositoryInterface;
use App\Domain\Users\Services\AccountRules;
use App\Domain\Users\ValueObjects\UserStatus;

/**
 * Creating and editing one account: its normalised fields, every rule it must pass, and the write itself.
 */
final class AccountEdits
{
    public function __construct(
        private readonly UserAccountRepositoryInterface $users,
        private readonly RoleRepositoryInterface $roles,
        private readonly RoleAssignments $assignments,
        private readonly AccountSecurityPort $security,
    ) {}

    /** @return array{name: string, username: string, email: string|null, phone: string|null, staff_code: string|null} */
    public static function fields(SaveUserAccountCommand $command): array
    {
        return [
            'name' => trim($command->name),
            'username' => AccountRules::normalizeUsername($command->username),
            'email' => AccountRules::normalizeEmail($command->email),
            'phone' => AccountRules::normalizePhone($command->phone),
            'staff_code' => AccountRules::normalizeStaffCode($command->staffCode),
        ];
    }

    /**
     * Why the account cannot be saved, or null — checked in this order: the account, its fields, the password, the
     * values another account holds, the teacher link, the roles.
     *
     * @param  array{name: string, username: string, email: string|null, phone: string|null, staff_code: string|null}  $fields
     * @param  list<int>  $roleIds
     */
    public function error(SaveUserAccountCommand $command, array $fields, array $roleIds): ?string
    {
        return $this->accountError($command)
            ?? AccountRules::nameError($fields['name'])
            ?? AccountRules::usernameError($fields['username'])
            ?? AccountRules::emailError($fields['email'])
            ?? AccountRules::phoneError($fields['phone'])
            ?? AccountRules::staffCodeError($fields['staff_code'])
            ?? $this->passwordError($command)
            ?? $this->takenError($fields, $command->userId)
            ?? ($command->teacherId === null ? null : $this->users->teacherLinkError($command->teacherId, (int) $command->userId, $command->schoolId))
            ?? $this->assignments->unusableRoleError($roleIds);
    }

    /**
     * Creates or updates the account, links the teacher and gives the roles; returns its id. Inside the caller's
     * transaction.
     *
     * @param  array{name: string, username: string, email: string|null, phone: string|null, staff_code: string|null}  $fields
     * @param  list<int>  $roleIds
     */
    public function save(SaveUserAccountCommand $command, array $fields, array $roleIds): int
    {
        $now = (new \DateTimeImmutable)->format('Y-m-d H:i:s');
        $row = $fields + ['updated_by' => $command->actorId, 'updated_at' => $now];
        if ($command->userId === null) {
            $userId = $this->users->create($row + [
                'password' => $this->security->hash((string) $command->password),
                'must_change_password' => $command->mustChangePassword,
                'status' => UserStatus::Active->value,
                'created_at' => $now,
            ]);
        } else {
            $userId = $command->userId;
            $this->users->update($userId, $row);
            if ($command->password !== null) {
                $this->users->setPassword($userId, $this->security->hash($command->password), $command->mustChangePassword, $command->actorId);
            }
        }
        $this->users->linkTeacher($userId, $command->teacherId);
        foreach ($roleIds as $roleId) {
            $this->roles->assign($userId, $roleId, $command->schoolId, substr($now, 0, 10), $command->actorId);
        }

        return $userId;
    }

    /** An existing account must be found in the school. */
    private function accountError(SaveUserAccountCommand $command): ?string
    {
        if ($command->userId === null) {
            return null;
        }
        $found = $this->users->find($command->userId) !== null && $this->users->allInSchool([$command->userId], $command->schoolId);

        return $found ? null : 'users.errors.not_found';
    }

    /** A new account needs a password; an existing one only when it is changed. */
    private function passwordError(SaveUserAccountCommand $command): ?string
    {
        return $command->userId === null || $command->password !== null ? AccountRules::passwordError((string) $command->password) : null;
    }

    /** @param  array{username: string, email: string|null, staff_code: string|null}  $fields */
    private function takenError(array $fields, ?int $userId): ?string
    {
        foreach (['username' => $fields['username'], 'email' => $fields['email'], 'staff_code' => $fields['staff_code']] as $field => $value) {
            if ($value !== null && $this->users->isTaken($field, $value, $userId)) {
                return 'users.errors.'.$field.'_taken';
            }
        }

        return null;
    }
}
