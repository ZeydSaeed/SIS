<?php

namespace App\Application\Grading\Commands;

use App\Application\Contracts\Command;

/** «تطبيق الإجراء» (owner's request, 2026-12-05): one workflow step on several sheets of the review list. */
final readonly class ApplySheetActionCommand implements Command
{
    /** @param  list<int>  $sheetIds */
    public function __construct(
        public int $schoolId,
        public array $sheetIds,
        /** The state to set: 1 draft, 3 under review, 4 approved, 5 locked. */
        public int $target,
        public ?string $note,
        public int $actorUserId,
        public string $idempotencyKey,
    ) {}
}
