<?php

namespace App\Application\Grading\Commands;

use App\Application\Contracts\Command;

/** Calculate and record the subject results of one section (approved marks only). */
final readonly class CommitSubjectResultsCommand implements Command
{
    public function __construct(
        public int $schoolId,
        public int $academicYearId,
        public int $sectionId,
        public int $subjectId,
        public int $actorUserId,
        public string $idempotencyKey,
    ) {}
}
