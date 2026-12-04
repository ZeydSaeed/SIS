<?php

namespace App\Http\Requests\Exams;

use App\Infrastructure\Persistence\Eloquent\ExamRecord;
use App\Security\Validation\SecuritySensitiveFieldGuard;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Base of every assessment-plan write (DEC-062..065): exam.type.manage (plans shape how marks combine, the same
 * authority as exam types and weights), an idempotency key, and no school or id smuggled in the body.
 */
abstract class AssessmentPlanRequest extends FormRequest
{
    use RequiresExamIdempotencyKey;

    public function authorize(): bool
    {
        return $this->user()?->can('manageTypes', ExamRecord::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return array_merge($this->planRules(), [
            'school_id' => ['prohibited'],
            'id' => ['prohibited'],
        ], SecuritySensitiveFieldGuard::prohibitedRules());
    }

    /** @return array<string, mixed> */
    abstract protected function planRules(): array;
}
