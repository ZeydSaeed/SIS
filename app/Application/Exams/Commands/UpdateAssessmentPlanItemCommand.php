<?php

namespace App\Application\Exams\Commands;

use App\Application\Contracts\Command;

/** Change the fields of one item of a draft plan (its kind stays). */
final readonly class UpdateAssessmentPlanItemCommand implements Command
{
    public function __construct(
        public int $schoolId,
        public int $planId,
        public int $itemId,
        public string $title,
        public int $kind,
        public ?int $termId,
        public ?int $examTypeId,
        public ?int $deliveryMode,
        public ?int $aggregation,
        public ?string $maxScore,
        public ?string $weight,
        public int $actorUserId,
        public string $idempotencyKey,
        public ?string $correlationId = null,
        // «نظام الدرجات» (ADR-026).
        public ?string $titleEn = null,
        public ?string $passScore = null,
        public bool $isRequired = true,
        public ?int $componentType = null,
        public ?string $function = null,
        public ?string $functionArg = null,
        public ?int $evaluationType = null,
        public ?array $functionParams = null,
        /** @var list<int>|null */
        public ?array $sources = null,
        public bool $isFinal = false,
        public ?string $abbreviation = null,
    ) {}
}
