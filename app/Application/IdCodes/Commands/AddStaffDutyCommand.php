<?php

namespace App\Application\IdCodes\Commands;

use App\Application\Contracts\Command;

/**
 * «المناصب والواجبات» › a duty for a person of the school — a teacher, an account or an HR employee — in a duty
 * category (رئيس القسم، عضو اللجنة الامتحانية…). The duty gets its own code at once when `issueCode` is set.
 */
final readonly class AddStaffDutyCommand implements Command
{
    public const PERSON_TYPES = ['teacher', 'user', 'employee'];

    public function __construct(
        public int $schoolId,
        public int $academicYearId,
        public int $categoryId,
        public string $personType,
        public int $personId,
        public ?string $title,
        public string $effectiveFrom,
        public bool $issueCode,
        public int $actorId,
        public string $idempotencyKey,
    ) {}
}
