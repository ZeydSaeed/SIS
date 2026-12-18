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
        /**
         * DEC-088: approve / return «as the committee's chair» (the portal's committee desk) — allowed when the server
         * finds the actor chairing an active committee of the sheet's year today, without the approve permission.
         */
        public bool $asCommitteeChair = false,
    ) {}
}
