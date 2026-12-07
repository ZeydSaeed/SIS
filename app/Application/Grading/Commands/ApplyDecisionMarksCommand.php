<?php

namespace App\Application\Grading\Commands;

use App\Application\Contracts\Command;

/**
 * «توزيع درجات القرار» on one section: the year's decision marks, worked out again from the approved marks — with the
 * budget and priorities of the window (null = the kept ones) and the section's results committed after (DEC-078).
 */
final readonly class ApplyDecisionMarksCommand implements Command
{
    public function __construct(
        public int $schoolId,
        public int $academicYearId,
        public int $sectionId,
        public int $actorUserId,
        public string $idempotencyKey,
        public ?string $budget = null,
        /** @var list<array{kind: string, id: int}>|null */
        public ?array $priorities = null,
        public bool $commit = false,
    ) {}
}
