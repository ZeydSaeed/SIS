<?php

namespace App\Domain\Exams\Data;

use App\Domain\Exams\ValueObjects\AssessmentPlanStatus;

final readonly class AssessmentPlanSnapshot
{
    public function __construct(
        public int $id,
        public int $schoolId,
        public int $academicYearId,
        public string $code,
        public string $name,
        public AssessmentPlanStatus $status,
        public int $versionNo,
        public ?int $basedOnPlanId,
        public ?string $effectiveFrom,
        public ?string $effectiveTo,
        /** «نظام الدرجات» settings (ADR-026): subject pass score (null = the subject's pass grade), decimals, HOLD fields. */
        public ?string $passScore = null,
        public int $decimals = 2,
        public ?int $maxFailedSubjects = null,
        public ?string $decisionCap = null,
        /** «نوع المخطط» (2026-12-04): a listed type or a typed one. */
        public ?string $schemeType = null,
    ) {}
}
