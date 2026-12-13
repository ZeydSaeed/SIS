<?php

namespace App\Http\Requests\IdCodes;

use App\Application\IdCodes\Commands\AddStaffDutyCommand;
use App\Application\IdCodes\Commands\IssueIdCodesCommand;
use App\Domain\IdCodes\Services\IdCodeCategoryRules;
use App\Domain\IdCodes\ValueObjects\IdCodeKind;
use App\Domain\IdCodes\ValueObjects\ValidityMode;
use App\Http\Requests\Organization\RequiresOrganizationIdempotencyKey;
use App\Security\Validation\SecuritySensitiveFieldGuard;
use Illuminate\Foundation\Http\FormRequest;

/**
 * «الأرقام التعريفية» writes. The fine permission of each action (issue / duties / settings) is checked first by
 * EnforceRoutePermission; this checks the module permission. Fields per action come from the route name. The kind
 * comes as its slug (students / teachers / duties); `state` and `status` are protected names, so the category's
 * on/off is `is_active`.
 */
class ManageIdCodesRequest extends FormRequest
{
    use RequiresOrganizationIdempotencyKey;

    public const MAX_IDS = 200;

    public function authorize(): bool
    {
        return $this->user()?->can('manageIdCodes') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $kinds = implode(',', array_map(static fn (IdCodeKind $k): string => $k->slug(), IdCodeKind::cases()));
        $fields = match ($this->route()?->getName()) {
            'id-codes.issue' => [
                'kind' => ['required', 'string', 'in:'.$kinds],
                'target' => ['required', 'string', 'in:'.implode(',', IssueIdCodesCommand::TARGETS)],
                'ids' => ['required_if:target,selected', 'array', 'max:'.self::MAX_IDS],
                'ids.*' => ['integer', 'min:1'],
            ],
            'id-codes.revoke' => [
                'kind' => ['required', 'string', 'in:'.$kinds],
                'ids' => ['required', 'array', 'min:1', 'max:'.self::MAX_IDS],
                'ids.*' => ['integer', 'min:1'],
            ],
            'id-codes.categories.store', 'id-codes.categories.update' => [
                'kind' => ['required', 'integer', 'in:'.implode(',', array_map(static fn (IdCodeKind $k): int => $k->value, IdCodeKind::cases()))],
                'name' => ['required', 'string', 'max:'.IdCodeCategoryRules::MAX_NAME],
                'prefix' => ['required', 'string', 'size:1', 'regex:/^[A-Za-z]$/'],
                'role_code' => ['nullable', 'string', 'max:50'],
                'validity_mode' => ['required', 'integer', 'in:'.implode(',', ValidityMode::values())],
                'validity_value' => ['nullable', 'integer', 'min:1', 'max:'.IdCodeCategoryRules::MAX_VALUE],
                'renew_on_promotion' => ['boolean'],
                'is_active' => ['boolean'],
            ],
            'id-codes.duties.store' => [
                'category_id' => ['required', 'integer', 'min:1'],
                'person_type' => ['required', 'string', 'in:'.implode(',', AddStaffDutyCommand::PERSON_TYPES)],
                'person_id' => ['required', 'integer', 'min:1'],
                'title' => ['nullable', 'string', 'max:150'],
                'effective_from' => ['required', 'date_format:Y-m-d'],
                'issue_code' => ['boolean'],
            ],
            'id-codes.duties.end' => [
                'effective_to' => ['required', 'date_format:Y-m-d'],
            ],
            default => [],
        };

        return array_merge($fields, ['school_id' => ['prohibited'], 'code' => ['prohibited']], SecuritySensitiveFieldGuard::prohibitedRules());
    }

    public function kind(): int
    {
        return IdCodeKind::fromSlug((string) $this->validated('kind'))?->value ?? 0;
    }

    /** @return list<int> */
    public function ids(): array
    {
        return array_values(array_unique(array_map('intval', (array) ($this->validated('ids') ?? []))));
    }
}
