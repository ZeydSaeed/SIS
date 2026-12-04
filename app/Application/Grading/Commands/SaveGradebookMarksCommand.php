<?php

namespace App\Application\Grading\Commands;

use App\Application\Contracts\Command;

/** Save typed / pasted marks of one gradebook sheet (draft only). */
final readonly class SaveGradebookMarksCommand implements Command
{
    public function __construct(
        public int $schoolId,
        public int $academicYearId,
        public int $sectionId,
        public int $subjectId,
        public int $itemId,
        public /** @var list<array{enrollment_id: int, item_id: int, value: ?string}> */
        array $rows,
        public ?int $lockVersion,
        public int $actorUserId,
        public string $idempotencyKey,
    ) {}
}
