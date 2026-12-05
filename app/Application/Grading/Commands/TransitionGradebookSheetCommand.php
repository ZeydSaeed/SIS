<?php

namespace App\Application\Grading\Commands;

use App\Application\Contracts\Command;

/** One workflow step of a sheet: submit, take, approve, return, lock or reopen. */
final readonly class TransitionGradebookSheetCommand implements Command
{
    public function __construct(
        public int $schoolId,
        public int $sheetId,
        public string $action,
        public ?string $note,
        public ?int $lockVersion,
        public int $actorUserId,
        public string $idempotencyKey,
        /** The state to set (the review list): the step is chosen from the sheet's state; `action` is then ignored. */
        public ?int $target = null,
    ) {}
}
