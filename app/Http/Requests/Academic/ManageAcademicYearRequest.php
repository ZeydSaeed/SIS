<?php

namespace App\Http\Requests\Academic;

use App\Domain\Academic\Services\AcademicYearCalendarRules;
use App\Domain\Academic\Services\AcademicYearGuard;
use App\Domain\Academic\ValueObjects\AcademicYearStatus;
use App\Http\Requests\Organization\RequiresOrganizationIdempotencyKey;
use App\Security\Validation\SecuritySensitiveFieldGuard;
use Illuminate\Foundation\Http\FormRequest;

/**
 * «السنوات الدراسية» writes. Years are shared by every school, so only holders of the directorates permission
 * (shared reference data) may change them. Fields per action come from the route name. The state is `year_status`
 * (`status` is a protected field name — SecuritySensitiveFieldGuard).
 */
class ManageAcademicYearRequest extends FormRequest
{
    use RequiresOrganizationIdempotencyKey;

    private const MAX_ROWS = 40;

    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && $user->can('manageDirectorates');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $fields = match ($this->route()?->getName()) {
            'organization.academic-years.store' => ['code' => ['required', 'string', 'max:'.AcademicYearGuard::MAX_CODE]] + $this->yearRules(),
            'organization.academic-years.update' => $this->yearRules(),
            'organization.academic-years.status' => $this->idRules() + ['year_status' => ['required', 'integer', 'in:'.implode(',', AcademicYearStatus::values())]],
            'organization.academic-years.appearance' => $this->idRules() + [
                'abbreviation' => ['nullable', 'string', 'max:20'],
                'color_hue' => ['nullable', 'integer', 'min:0', 'max:359'],
            ],
            'organization.academic-years.delete' => $this->idRules(),
            default => [],
        };

        return array_merge($fields, ['school_id' => ['prohibited']], SecuritySensitiveFieldGuard::prohibitedRules());
    }

    /** `ids` may come as «1,4,7» (the colour dialog sends single values) or as an array. */
    protected function prepareForValidation(): void
    {
        $ids = $this->input('ids');
        if (is_string($ids) || is_int($ids)) {
            $this->merge(['ids' => array_values(array_filter(explode(',', (string) $ids), static fn (string $v): bool => trim($v) !== ''))]);
        }
    }

    /** @return array<string, mixed> */
    private function idRules(): array
    {
        return ['ids' => ['required', 'array', 'min:1', 'max:200'], 'ids.*' => ['integer', 'min:1']];
    }

    /** @return array<string, mixed> */
    private function yearRules(): array
    {
        $date = ['required', 'date_format:Y-m-d'];

        return [
            'name' => ['required', 'string', 'max:'.AcademicYearGuard::MAX_NAME],
            'start_date' => $date,
            'end_date' => ['required', 'date_format:Y-m-d', 'after:start_date'],
            'year_status' => ['required', 'integer', 'in:'.implode(',', AcademicYearStatus::values())],
            'make_current' => ['sometimes', 'boolean'],
            'terms' => ['required', 'array', 'min:1', 'max:20'],
            'terms.*.id' => ['nullable', 'integer', 'min:1'],
            'terms.*.code' => ['required', 'string', 'max:20'],
            'terms.*.name' => ['required', 'string', 'max:100'],
            'terms.*.start_date' => $date,
            'terms.*.end_date' => $date,
            'breaks' => ['present', 'array', 'max:'.self::MAX_ROWS],
            'breaks.*.id' => ['nullable', 'integer', 'min:1'],
            'breaks.*.name' => ['required', 'string', 'max:'.AcademicYearCalendarRules::MAX_BREAK_NAME],
            'breaks.*.type' => ['required', 'integer', 'in:'.implode(',', AcademicYearCalendarRules::BREAK_TYPES)],
            'breaks.*.start_date' => $date,
            'breaks.*.end_date' => $date,
            'events' => ['present', 'array', 'max:'.self::MAX_ROWS],
            'events.*.id' => ['nullable', 'integer', 'min:1'],
            'events.*.name' => ['required', 'string', 'max:'.AcademicYearCalendarRules::MAX_EVENT_NAME],
            'events.*.type' => ['required', 'integer', 'in:'.implode(',', AcademicYearCalendarRules::EVENT_TYPES)],
            'events.*.start_date' => $date,
            'events.*.end_date' => $date,
        ];
    }

    /**
     * The validated rows as the command takes them (terms keep the order they were given in).
     *
     * @return array{terms: list<array{id: ?int, code: string, name: string, order: int, start: string, end: string}>, breaks: list<array{id: ?int, name: string, type: int, start: string, end: string}>, events: list<array{id: ?int, name: string, type: int, start: string, end: string}>}
     */
    public function calendar(): array
    {
        $id = static fn (array $r): ?int => isset($r['id']) && $r['id'] !== null ? (int) $r['id'] : null;
        $dated = static fn (array $r): array => ['id' => $id($r), 'name' => (string) $r['name'], 'type' => (int) $r['type'], 'start' => (string) $r['start_date'], 'end' => (string) $r['end_date']];
        $terms = [];
        foreach (array_values((array) $this->validated('terms', [])) as $i => $r) {
            $terms[] = ['id' => $id($r), 'code' => (string) $r['code'], 'name' => (string) $r['name'], 'order' => $i + 1, 'start' => (string) $r['start_date'], 'end' => (string) $r['end_date']];
        }

        return [
            'terms' => $terms,
            'breaks' => array_map($dated, array_values((array) $this->validated('breaks', []))),
            'events' => array_map($dated, array_values((array) $this->validated('events', []))),
        ];
    }

    /** @return list<int> */
    public function ids(): array
    {
        return array_values(array_unique(array_map('intval', (array) $this->validated('ids', []))));
    }
}
