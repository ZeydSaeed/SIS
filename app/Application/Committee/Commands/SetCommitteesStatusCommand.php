<?php

namespace App\Application\Committee\Commands;

use App\Application\Contracts\Command;

/** «حلّ اللجنة» / «إعادة تفعيلها» (لا تُحذف). */
final readonly class SetCommitteesStatusCommand implements Command
{
    /**
     * @param  list<int>  $committeeIds
     */
    public function __construct(
        public int $schoolId,
        public int $actorId,
        public array $committeeIds,
        public int $status,
        public ?string $idempotencyKey,
    ) {}
}
