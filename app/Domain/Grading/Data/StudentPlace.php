<?php

namespace App\Domain\Grading\Data;

/** A student's active enrollment in a section: where they study (for plans and teacher coverage). */
final readonly class StudentPlace
{
    public function __construct(
        public int $enrollmentId,
        public int $studentId,
        public string $name,
        public ?int $branchId,
        public ?int $departmentId,
        public int $classId,
        public int $sectionId,
        public ?string $number = null,
    ) {}
}
