<?php

namespace App\Application\Grading\Commands;

use App\Application\Contracts\Command;

/** Correct one mark of an approved / locked sheet (grades.correct, with a reason). */
final readonly class CorrectGradebookMarkCommand implements Command
{
    public function __construct(
        public int $schoolId,
        public int $sheetId,
        public int $enrollmentId,
        public int $itemId,
        public ?string $value,
        public string $reason,
        public int $actorUserId,
        public string $idempotencyKey,
    ) {}
}
