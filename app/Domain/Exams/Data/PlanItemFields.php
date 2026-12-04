<?php

namespace App\Domain\Exams\Data;

use App\Domain\Exams\ValueObjects\DeliveryMode;
use App\Domain\Exams\ValueObjects\PlanAggregation;
use App\Domain\Exams\ValueObjects\PlanFunction;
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
        /** «دالة» (aggregation 4): the function and its number (n, or a pass percentage); a school's own evaluation type (>= 100). */
        public ?PlanFunction $function = null,
        public ?string $functionArg = null,
        public ?int $evaluationType = null,
        /** The condition of a conditional function (PlanFunction::normalizeParams). @var array<string, string>|null */
        public ?array $functionParams = null,
    ) {}
}
