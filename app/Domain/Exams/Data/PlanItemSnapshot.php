<?php

namespace App\Domain\Exams\Data;

use App\Domain\Exams\ValueObjects\DeliveryMode;
use App\Domain\Exams\ValueObjects\PlanAggregation;
use App\Domain\Exams\ValueObjects\PlanItemKind;

/** One node of an assessment plan tree. Scores and weights are decimal strings with two places ("100.00"). */
final readonly class PlanItemSnapshot
{
    public function __construct(
        public int $id,
        public int $planId,
        public ?int $parentId,
        public PlanItemKind $kind,
        public string $title,
        public ?int $termId,
        public ?int $examTypeId,
        public ?DeliveryMode $deliveryMode,
        public ?PlanAggregation $aggregation,
        public ?string $maxScore,
        public ?string $weight,
        public int $sortOrder,
        /** «نظام الدرجات» (ADR-026): English title, independent pass score, required flag, component type (1–13, 99). */
        public ?string $titleEn = null,
        public ?string $passScore = null,
        public bool $isRequired = true,
        public ?int $componentType = null,
    ) {}
}
