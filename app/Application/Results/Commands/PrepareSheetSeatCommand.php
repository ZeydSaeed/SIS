<?php

namespace App\Application\Results\Commands;

use App\Application\Contracts\Command;

/**
 * Make sure the seat exists for a mark entered directly on the «النتائج» sheet (owner's decision, 2026-11-30): the
 * term's exam of the mark type, the subject's session (open) and the student's seat — each created only when missing,
 * through the exam administration commands.
 */
final readonly class PrepareSheetSeatCommand implements Command
{
    public function __construct(
        public int $schoolId,
        public int $academicYearId,
        public int $termId,
        public int $examTypeId,
        public int $subjectId,
        public int $enrollmentId,
        public int $actorUserId,
        public string $idempotencyKey,
    ) {}
}
