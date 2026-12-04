<?php

namespace App\Application\Grading\Commands;

use App\Application\Contracts\Command;

/** Approve, reject or cancel an adjustment or an exemption. */
final readonly class DecideGradingDecisionCommand implements Command
{
    public function __construct(
        public string $kind,
        public int $schoolId,
        public int $id,
        public int $status,
        public ?string $note,
        public int $actorUserId,
        public string $idempotencyKey,
    ) {}
}
