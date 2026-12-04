<?php

namespace App\Domain\Grading\Data;

use App\Domain\Grading\ValueObjects\GradebookSheetStatus;

/** One gradebook sheet (grading.gradebook_sheets): one entry period of one subject in one section. */
final readonly class SheetRecord
{
    public function __construct(
        public int $id,
        public int $schoolId,
        public int $academicYearId,
        public int $planId,
        public int $itemId,
        public int $subjectId,
        public int $sectionId,
        public GradebookSheetStatus $status,
        public int $lockVersion,
        public ?int $submittedBy,
        public ?int $approvedBy,
    ) {}
}
