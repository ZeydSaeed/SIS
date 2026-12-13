<?php

namespace App\Http\Requests\Enrollment;

use App\Domain\Enrollment\Services\EnrollmentStructureGuard;
use App\Security\Authorization\Contracts\AuthorizationServiceInterface;
use App\Security\Authorization\EnrollmentSchoolAccessService;
use App\Security\Authorization\Permission;
use App\Security\Validation\SecuritySensitiveFieldGuard;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;

/** «الصفوف والشعب» — create (POST, class_id required) or edit (PATCH) a section and its homeroom teacher. */
class SaveSectionRequest extends FormRequest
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
            'class_id' => [$this->isMethod('post') ? 'required' : 'prohibited', 'integer', 'min:1'],
            'name' => ['required', 'string', 'max:'.EnrollmentStructureGuard::MAX_NAME_LENGTH],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:'.EnrollmentStructureGuard::MAX_CAPACITY],
            'homeroom_teacher_id' => ['nullable', 'integer', 'min:1'],
            'school_id' => ['prohibited'],
            'status' => ['sometimes', 'integer', 'in:1,2'],
            // «الصفوف والشعب» details (2026-12-13): sent together (`with_details`), else left as they are.
            'with_details' => ['sometimes', 'boolean'],
            'max_capacity' => ['nullable', 'integer', 'min:1', 'max:'.EnrollmentStructureGuard::MAX_CAPACITY],
            'description' => ['nullable', 'string', 'max:'.EnrollmentStructureGuard::MAX_DESCRIPTION_LENGTH],
            'code' => ['nullable', 'string', 'max:'.EnrollmentStructureGuard::MAX_CODE_LENGTH],
        ],
            // «الحالة» (نشط / غير نشط) is part of this form (in:1,2 above) — every other sensitive field stays prohibited.
            Arr::except(SecuritySensitiveFieldGuard::prohibitedRules(), ['status']),
        );
    }
}
