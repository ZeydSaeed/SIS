<?php

namespace App\Application\Users\Commands;

use App\Application\Contracts\Command;

/**
 * «إنشاء حسابات المعلمين» (PD-015): an account for each of the school's teachers without one — the selected ones, or
 * all (`teacherIds` null). Username and staff code = the teacher's identification number; role «مدرس»; a temporary
 * password to change at the first sign-in; the account inactive until an administrator activates it.
 */
final readonly class CreateTeacherAccountsCommand implements Command
{
    /** @param  list<int>|null  $teacherIds */
    public function __construct(
        public int $schoolId,
        public int $actorId,
        public ?array $teacherIds,
        public ?string $idempotencyKey,
    ) {}
}
