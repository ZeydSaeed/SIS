<?php

namespace App\Application\Exams\Commands;

use App\Application\Contracts\Command;

/** «نظام الدرجات» — the grading settings of a draft plan (ADR-026): pass score, decimals, HOLD fields. */
final readonly class SetAssessmentPlanSettingsCommand implements Command
{
    public function __construct(
        public int $schoolId,
        public int $planId,
        public ?string $passScore,
        public int $decimals,
        public ?int $maxFailedSubjects,
        public ?string $decisionCap,
        public int $actorUserId,
        public string $idempotencyKey,
        public ?string $correlationId = null,
    ) {}
}
