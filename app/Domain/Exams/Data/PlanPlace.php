<?php

namespace App\Domain\Exams\Data;

/** A concrete place a plan is looked up for: a student's branch, specialization, class, section, and a subject. */
final readonly class PlanPlace
{
    public function __construct(
        public ?int $branchId,
        public ?int $departmentId,
        public ?int $classId,
        public ?int $sectionId,
        public ?int $subjectId,
    ) {}
}
