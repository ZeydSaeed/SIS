<?php

namespace App\Http\Requests\Results;

use App\Infrastructure\Persistence\Eloquent\StudentGradeRecord;
use App\Security\Validation\SecuritySensitiveFieldGuard;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A mark entered directly on the «النتائج» sheet (DEC-061): the student's enrollment, the subject, the term and the
 * mark type — no exam. The seat scope is checked once the seat is known (the controller), as on «الدرجات».
 */
class EnterSheetMarkRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', StudentGradeRecord::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return array_merge([
            'academic_year_id' => ['required', 'integer', 'min:1'],
            'term_id' => ['required', 'integer', 'min:1'],
            'exam_type_id' => ['required', 'integer', 'min:1'],
            'enrollment_id' => ['required', 'integer', 'min:1'],
            'subject_id' => ['required', 'integer', 'min:1'],
            'score' => ['nullable', 'numeric'],
            'is_absent' => ['required', 'boolean'],
            'student_id' => ['prohibited'],
            'exam_enrollment_id' => ['prohibited'],
        ], SecuritySensitiveFieldGuard::prohibitedRules());
    }
}
