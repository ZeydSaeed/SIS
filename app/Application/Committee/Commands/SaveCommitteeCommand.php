<?php

namespace App\Application\Committee\Commands;

use App\Application\Contracts\Command;

/** «لجنة جديدة» / «تعديل اللجنة»: اسمها ونوعها ورقم الأمر الإداري وتاريخ تشكيلها وملاحظاتها. */
final readonly class SaveCommitteeCommand implements Command
{
    public function __construct(
        public int $schoolId,
        public int $academicYearId,
        public int $actorId,
        public ?int $committeeId,
        public string $name,
        public int $kind,
        public ?string $decreeNo,
        public ?string $formedOn,
        public ?string $notes,
        public ?string $idempotencyKey,
    ) {}
}
