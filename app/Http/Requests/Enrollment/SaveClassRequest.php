<?php

namespace App\Http\Requests\Enrollment;

use App\Domain\Enrollment\Services\EnrollmentStructureGuard;
use App\Domain\Enrollment\ValueObjects\SectionLetter;
use App\Security\Authorization\Contracts\AuthorizationServiceInterface;
use App\Security\Authorization\EnrollmentSchoolAccessService;
use App\Security\Authorization\Permission;
use App\Security\Validation\SecuritySensitiveFieldGuard;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;

/** «الصفوف والشعب» — create (POST, academic_year_id required) or edit (PATCH) a class. */
class SaveClassRequest extends FormRequest
{
    use RequiresEnrollmentIdempotencyKey;

    public function authorize(): bool
    {
        $user = $this->user();
        if ($user === null) {
            return false;
        }

        return app(AuthorizationServiceInterface::class)->userHasPermission($user, Permission::ENROLLMENT_UPDATE)
            && app(EnrollmentSchoolAccessService::class)->canAccessEnrollment($user);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return array_merge([
            'academic_year_id' => [$this->isMethod('post') ? 'required' : 'prohibited', 'integer', 'min:1'],
            // Optional since 2026-12-13: without it the class takes the grade level named like it.
            'grade_level_id' => ['nullable', 'integer', 'min:1'],
            'name' => ['required', 'string', 'max:'.EnrollmentStructureGuard::MAX_NAME_LENGTH],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:'.EnrollmentStructureGuard::MAX_CAPACITY],
            'school_id' => ['prohibited'],
            'status' => ['sometimes', 'integer', 'in:1,2'],
            // Optional sections created with a new class: A / B / C or another name («أخرى», 2026-12-13).
            'sections' => [$this->isMethod('post') ? 'sometimes' : 'prohibited', 'array', 'max:10'],
            'sections.*' => ['string', 'max:'.SectionLetter::MAX_OTHER, 'distinct'],
            // «الصفوف والشعب» details (2026-12-13): sent together (`with_details`), else left as they are.
            'with_details' => ['sometimes', 'boolean'],
            'branch_id' => ['nullable', 'integer', 'min:1'],
            'department_id' => ['nullable', 'integer', 'min:1'],
            'description' => ['nullable', 'string', 'max:'.EnrollmentStructureGuard::MAX_DESCRIPTION_LENGTH],
            'code' => ['nullable', 'string', 'max:'.EnrollmentStructureGuard::MAX_CODE_LENGTH],
        ],
            // «الحالة» (نشط / غير نشط) is part of this form (in:1,2 above) — every other sensitive field stays prohibited.
            Arr::except(SecuritySensitiveFieldGuard::prohibitedRules(), ['status']),
        );
    }
}
