<?php

namespace App\Application\Enrollment\Commands;

use App\Application\Contracts\Command;

final readonly class CreateClassCommand implements Command
{
    public function __construct(
        public int $schoolId,
        public int $academicYearId,
        public int $gradeLevelId,
        public string $name,
        public ?int $capacity,
        public ?string $idempotencyKey,
        /** «الحالة» from the form: 1 نشط · 2 غير نشط; null keeps it (new rows start active). */
        public ?int $status = null,
        /** «الصفوف والشعب» details (2026-12-13); written only when `withDetails` (older callers leave them as they are). */
        public bool $withDetails = false,
        public ?int $branchId = null,
        public ?int $departmentId = null,
        public ?string $description = null,
        /** A typed code; null = generated (new) / unchanged (edit). */
        public ?string $code = null,
    ) {}
}
