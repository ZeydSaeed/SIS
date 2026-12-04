<?php

namespace App\Domain\Grading\Data;

/**
 * One active teaching assignment (teachers.teaching_assignments): a subject in a branch, optionally narrowed to a
 * department, class and section, and optionally to a part of the subject (3 practical, 4 theory; null = all of it).
 */
final readonly class TeacherAssignment
{
    public function __construct(
        public int $subjectId,
        public int $branchId,
        public ?int $departmentId,
        public ?int $classId,
        public ?int $sectionId,
        public ?int $part,
    ) {}
}
