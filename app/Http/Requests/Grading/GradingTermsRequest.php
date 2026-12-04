<?php

namespace App\Http\Requests\Grading;

use App\Http\Requests\Exams\AssessmentPlanRequest;
use App\Security\Authorization\Permission;
use App\Security\Authorization\Contracts\AuthorizationServiceInterface;

/**
 * «الفصول الدراسية» of a year from «مخططات الدرجات». The terms are shared by every school (owner's decision,
 * 2026-12-04): besides the scheme authority (exam.type.manage) the user needs the academic catalogue's permission.
 */
final class GradingTermsRequest extends AssessmentPlanRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return parent::authorize() && $user !== null
            && app(AuthorizationServiceInterface::class)->userHasPermission($user, Permission::ENROLLMENT_CREATE);
    }

    protected function planRules(): array
    {
        return [
            'academic_year_id' => ['required', 'integer', 'min:1'],
            'terms' => ['required', 'array', 'min:1', 'max:20'],
            'terms.*.id' => ['nullable', 'integer', 'min:1'],
            'terms.*.code' => ['required', 'string', 'max:20'],
            'terms.*.name' => ['required', 'string', 'max:100'],
            'terms.*.order' => ['required', 'integer', 'between:1,20'],
            'terms.*.start' => ['required', 'date_format:Y-m-d'],
            'terms.*.end' => ['required', 'date_format:Y-m-d'],
        ];
    }
}
