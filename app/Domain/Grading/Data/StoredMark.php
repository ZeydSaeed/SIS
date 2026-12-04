<?php

namespace App\Domain\Grading\Data;

/** The current official grade row of one student and one plan item (exams.student_grades, assessment path). */
final readonly class StoredMark
{
    public function __construct(
        public int $id,
        public int $enrollmentId,
        public int $itemId,
        public Mark $mark,
        public bool $finalized,
        public ?int $enteredBy,
        public ?string $enteredAt,
    ) {}
}
