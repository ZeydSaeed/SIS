<?php

namespace App\Application\Committee\Commands;

use App\Application\Contracts\Command;

/** «إنهاء العضوية»: يبقى العضو في السجل بتاريخ انتهاء دوره. */
final readonly class EndCommitteeMembersCommand implements Command
{
    /**
     * @param  list<int>  $memberIds
     */
    public function __construct(
        public int $schoolId,
        public int $actorId,
        public int $committeeId,
        public array $memberIds,
        public ?string $idempotencyKey,
    ) {}
}
