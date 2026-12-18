<?php

namespace App\Application\Users\Support;

use App\Application\Users\Contracts\AccountSecurityPort;
use App\Domain\Users\Repositories\RoleRepositoryInterface;
use App\Domain\Users\Repositories\UserAccountRepositoryInterface;
use App\Domain\Users\Services\AccountRules;
use App\Domain\Users\ValueObjects\UserStatus;

/**
 * Creates inactive accounts for teachers (inside the caller's transaction): the teacher's code is the username and
 * the staff code; a code that is invalid or already someone's is skipped, never overwritten.
 */
final class TeacherAccounts
{
    public function __construct(
        private readonly UserAccountRepositoryInterface $users,
        private readonly RoleRepositoryInterface $roles,
        private readonly AccountSecurityPort $security,
    ) {}

    /**
     * @param  list<array{id: int, name: string, code: string}>  $teachers
     * @return list<int> the accounts created
     *
     * `$status`: inactive for the staff accounts (PD-015); active for the code portal's internal accounts (DEC-086),
     * whose password stays random and unknown, so they never sign in by password.
     */
    public function create(int $schoolId, array $teachers, int $roleId, int $actorId, UserStatus $status = UserStatus::Inactive): array
    {
        $now = (new \DateTimeImmutable)->format('Y-m-d H:i:s');
        // One random, never-shown password for the batch: no one can sign in with it (the accounts start inactive and
        // the administrator sets a password when activating one) — and one hash keeps the request short.
        $unusable = $this->security->hash(TemporaryPassword::make(32));
        $created = [];
        foreach ($teachers as $teacher) {
            $username = AccountRules::normalizeUsername($teacher['code']);
            $staffCode = AccountRules::normalizeStaffCode($teacher['code']);
            if (! $this->usable($username, $staffCode)) {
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
                'status' => $status->value,
                'updated_by' => $actorId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $this->users->linkTeacher($userId, $teacher['id']);
            $this->roles->assign($userId, $roleId, $schoolId, substr($now, 0, 10), $actorId);
            $created[] = $userId;
        }

        return $created;
    }

    private function usable(string $username, ?string $staffCode): bool
    {
        return AccountRules::usernameError($username) === null
            && ! $this->users->isTaken('username', $username, null)
            && ($staffCode === null || ! $this->users->isTaken('staff_code', $staffCode, null));
    }
}
