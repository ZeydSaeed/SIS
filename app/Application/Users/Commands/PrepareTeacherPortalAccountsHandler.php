<?php

namespace App\Application\Users\Commands;

use App\Application\Contracts\Command;
use App\Application\Contracts\CommandHandler;
use App\Application\Users\Results\PrepareTeacherPortalAccountsResult;
use App\Application\Users\Results\UsersResult;
use App\Application\Users\Support\TeacherAccounts;
use App\Application\Users\Support\UsersWriter;
use App\Domain\Users\Repositories\RoleRepositoryInterface;
use App\Domain\Users\Repositories\UserAccountRepositoryInterface;
use App\Domain\Users\ValueObjects\UserStatus;

/**
 * «تجهيز المدرسين للإدخال» (DEC-086): the teacher opens their portal with the ID code alone, but the gradebook records
 * who entered every mark as an account (FKs, four-eyes, audit). So each coded teacher without one gets an internal
 * account — the existing teacher-accounts path (username = the code; a code already someone's is skipped, never
 * overwritten), ACTIVE (an inactive account holds no permission) with a random never-shown password, and only the
 * narrow role «مدرس البوابة». One transaction, idempotent. The caller checked the permissions.
 *
 * @implements CommandHandler<PrepareTeacherPortalAccountsCommand>
 */
final class PrepareTeacherPortalAccountsHandler implements CommandHandler
{
    private const COMMAND_NAME = 'PrepareTeacherPortalAccounts';

    public const PORTAL_TEACHER_ROLE = 'portal_teacher';

    public function __construct(
        private readonly UsersWriter $writer,
        private readonly UserAccountRepositoryInterface $users,
        private readonly RoleRepositoryInterface $roles,
        private readonly TeacherAccounts $accounts,
    ) {}

    public function handle(Command $command): UsersResult
    {
        assert($command instanceof PrepareTeacherPortalAccountsCommand);
        if (($replay = $this->writer->replay($command->idempotencyKey, self::COMMAND_NAME, PrepareTeacherPortalAccountsResult::class)) !== null) {
            return $replay;
        }
        $roleId = $this->roles->idByCode(self::PORTAL_TEACHER_ROLE);
        if ($roleId === null) {
            return PrepareTeacherPortalAccountsResult::failure('users.errors.role_not_found');
        }
        $teachers = $this->users->codedTeachersWithoutAccount($command->schoolId);
        if ($teachers === []) {
            return PrepareTeacherPortalAccountsResult::failure('users.errors.no_teachers_without_account');
        }
        $created = $this->writer->write((string) $command->idempotencyKey, self::COMMAND_NAME, 'teacher_portal_accounts', $command->actorId,
            function () use ($command, $teachers, $roleId): array {
                $created = $this->accounts->create($command->schoolId, $teachers, $roleId, $command->actorId, UserStatus::Active);

                return [$created, $created, ['user_ids' => $created]];
            });

        return PrepareTeacherPortalAccountsResult::success($created, [], false, count($created));
    }
}
