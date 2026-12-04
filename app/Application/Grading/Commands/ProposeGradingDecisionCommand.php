<?php

namespace App\Application\Grading\Commands;

use App\Application\Contracts\Command;

/** Propose an adjustment (decision mark …) or an exemption. */
final readonly class ProposeGradingDecisionCommand implements Command
{
    public function __construct(
        public string $kind,
        public int $schoolId,
        public /** @var array<string, mixed> */
        array $input,
        public int $actorUserId,
        public string $idempotencyKey,
    ) {}
}
