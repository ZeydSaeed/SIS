<?php

namespace App\Domain\Exams\Data;

use App\Domain\Exams\ValueObjects\DeliveryMode;
use App\Domain\Exams\ValueObjects\PlanAggregation;
use App\Domain\Exams\ValueObjects\PlanItemKind;

/** The editable fields of a plan item, already checked by AssessmentPlanRules::fields(). */
final readonly class PlanItemFields
{
    public function __construct(
        public PlanItemKind $kind,
        public string $title,
        public ?int $termId,
        public ?int $examTypeId,
        public ?DeliveryMode $deliveryMode,
        public ?PlanAggregation $aggregation,
        public ?string $maxScore,
        public ?string $weight,
        /** «نظام الدرجات» (ADR-026): English title, independent pass score, required flag, component type (1–13, 99). */
        public ?string $titleEn = null,
        public ?string $passScore = null,
        public bool $isRequired = true,
        public ?int $componentType = null,
    ) {}
}
