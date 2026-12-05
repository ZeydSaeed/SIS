<?php

namespace App\Domain\Exams\Data;

use App\Domain\Exams\ValueObjects\DeliveryMode;
use App\Domain\Exams\ValueObjects\PlanAggregation;
use App\Domain\Exams\ValueObjects\PlanFunction;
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
        /** «دالة» (aggregation 4): the function and its number (n, or a pass percentage); a school's own evaluation type (>= 100). */
        public ?PlanFunction $function = null,
        public ?string $functionArg = null,
        public ?int $evaluationType = null,
        /** The condition of a conditional function (PlanFunction::normalizeParams). @var array<string, string>|null */
        public ?array $functionParams = null,
        /** «يُحسب من»: ids of the items a computed item combines instead of its children. @var list<int>|null */
        public ?array $sources = null,
        /** The item whose mark is the subject's final mark («الدرجة النهائية للمادة»). */
        public bool $isFinal = false,
        /** «رمز الاختصار»: the item's short code in the tables (e.g. «ش 1»). */
        public ?string $abbreviation = null,
    ) {}

    /** «عنوان»: a calculated-kind item without aggregation only groups the items under it. */
    public function isHeading(): bool
    {
        return $this->kind === \App\Domain\Exams\ValueObjects\PlanItemKind::Group && $this->aggregation === null;
    }
}
