<?php

namespace App\Application\Users\Commands;

use App\Application\Contracts\Command;

/**
 * «إضافة مستخدم» / «تعديل» (owner's request, 2026-12-09): name, username, email, mobile, staff code, the teacher
 * record it stands for; a new account also takes its password and its first roles in the school.
 */
final readonly class SaveUserAccountCommand implements Command
{
    /** @param  list<int>  $roleIds */
    public function __construct(
        public int $schoolId,
        public int $actorId,
        public ?int $userId,
        public string $name,
        public string $username,
        public ?string $email,
        public ?string $phone,
        public ?string $staffCode,
        public ?string $password,
        public bool $mustChangePassword,
        public ?int $teacherId,
        public array $roleIds,
        public ?string $idempotencyKey,
    ) {}
}
