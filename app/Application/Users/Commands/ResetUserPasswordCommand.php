<?php

namespace App\Application\Users\Commands;

use App\Application\Contracts\Command;

/**
 * «إعادة تعيين كلمة المرور» of one or several accounts: a typed password (one account), or a new temporary one for
 * each (shown once to the administrator); the user changes it at the next sign-in when `mustChange`.
 */
final readonly class ResetUserPasswordCommand implements Command
{
    /** @param  list<int>  $userIds */
    public function __construct(
        public int $schoolId,
        public int $actorId,
        public array $userIds,
        public ?string $password,
        public bool $mustChange,
        public ?string $idempotencyKey,
    ) {}
}
