<?php

namespace App\Domain\Grading\Data;

/**
 * One active teaching assignment (teachers.teaching_assignments): a subject in a branch, optionally narrowed to a
 * department, class and section, and optionally to a part of the subject (3 practical, 4 theory; null = all of it).
 * `id` / `teacherId` (DEC-087): the row and its teacher, so «صلاحيات المدرسين» per teacher and per section apply.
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
        public ?int $id = null,
        public ?int $teacherId = null,
    ) {}
}
