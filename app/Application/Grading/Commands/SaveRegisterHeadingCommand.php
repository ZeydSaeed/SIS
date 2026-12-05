<?php

namespace App\Application\Grading\Commands;

use App\Application\Contracts\Command;

/** «ترويسة سجل الدرجات»: the register's editable heading of the school and year. */
final readonly class SaveRegisterHeadingCommand implements Command
{
    public function __construct(
        public int $schoolId,
        public int $academicYearId,
        /** @var array<string, mixed> */
        public array $template,
        public int $actorUserId,
        public string $idempotencyKey,
    ) {}
}
