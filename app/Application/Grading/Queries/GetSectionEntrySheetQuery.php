<?php

namespace App\Application\Grading\Queries;

/**
 * «النتائج» entry sheet (DEC-077): one section's marks in one entry period of the scheme — one component of it, or
 * every component (itemId null) — for the given subjects; `summary` instead of marks for the per-teacher and per-place
 * views.
 */
final readonly class GetSectionEntrySheetQuery
{
    /**
     * @param  list<int>  $subjectIds
     */
    public function __construct(
        public int $schoolId,
        public int $academicYearId,
        public int $sectionId,
        public array $subjectIds,
        public ?int $periodId,
        public ?int $itemId,
        public bool $summary = false,
    ) {}
}
