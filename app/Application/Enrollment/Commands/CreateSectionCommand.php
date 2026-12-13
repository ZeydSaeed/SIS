<?php

namespace App\Application\Enrollment\Commands;

use App\Application\Contracts\Command;

final readonly class CreateSectionCommand implements Command
{
    public function __construct(
        public int $schoolId,
        public int $classId,
        public string $name,
        public ?int $capacity,
        /** رائد الصف — an active teacher of the school in the class's academic year. */
        public ?int $homeroomTeacherId,
        public ?string $idempotencyKey,
        /** «الحالة» from the form: 1 نشط · 2 غير نشط; null keeps it (new rows start active). */
        public ?int $status = null,
        /** «الصفوف والشعب» details (2026-12-13); written only when `withDetails` (older callers leave them as they are). */
        public bool $withDetails = false,
        /** «الحد الأقصى»; `capacity` is «السعة المسموح بها». */
        public ?int $maxCapacity = null,
        public ?string $description = null,
        /** A typed code; null = generated (new) / unchanged (edit). */
        public ?string $code = null,
    ) {}
}
