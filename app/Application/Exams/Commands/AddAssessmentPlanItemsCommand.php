<?php

namespace App\Application\Exams\Commands;

use App\Application\Contracts\Command;

/** Add one item per title under a parent (null = top level) of a draft plan. */
final readonly class AddAssessmentPlanItemsCommand implements Command
{
    public function __construct(
        public int $schoolId,
        public int $planId,
        public ?int $parentId,
        /** @var list<string> */
        public array $titles,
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
