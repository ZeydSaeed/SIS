<?php

namespace App\Infrastructure\Persistence\Exams;

use App\Database\SchemaHelper;
use App\Domain\Exams\Data\AssessmentPlanSnapshot;
use App\Domain\Exams\Data\PlanItemFields;
use App\Domain\Exams\Data\PlanItemSnapshot;
use App\Domain\Exams\Data\PlanScope;
use App\Domain\Exams\Repositories\AssessmentPlanRepositoryInterface;
use App\Domain\Exams\ValueObjects\AssessmentPlanStatus;
use App\Domain\Exams\ValueObjects\DeliveryMode;
use App\Domain\Exams\ValueObjects\PlanAggregation;
use App\Domain\Exams\ValueObjects\PlanFunction;
use App\Domain\Exams\ValueObjects\PlanItemKind;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class EloquentAssessmentPlanRepository implements AssessmentPlanRepositoryInterface
{
    private const PLAN_COLUMNS = ['id', 'school_id', 'academic_year_id', 'code', 'name', 'status', 'version_no', 'based_on_plan_id', 'effective_from', 'effective_to', 'pass_score', 'decimals', 'max_failed_subjects', 'decision_cap', 'scheme_type'];

    private const ITEM_COLUMNS = ['id', 'plan_id', 'parent_id', 'kind', 'title', 'term_id', 'exam_type_id', 'delivery_mode', 'aggregation', 'max_score', 'weight', 'sort_order', 'title_en', 'pass_score', 'is_required', 'component_type', 'function_code', 'function_arg', 'evaluation_type', 'function_params', 'sources', 'is_final', 'abbreviation'];

    public function yearExists(int $academicYearId): bool
    {
        return DB::table(SchemaHelper::qualified('academic', 'academic_years'))->where('id', $academicYearId)->exists();
    }

    public function termsOfYear(int $academicYearId): array
    {
        return DB::table(SchemaHelper::qualified('academic', 'terms'))
            ->where('academic_year_id', $academicYearId)
            ->orderBy('term_order')->orderBy('id')
            ->get(['id', 'term_order'])
            ->map(static fn (object $r): array => ['id' => (int) $r->id, 'order' => (int) $r->term_order])
            ->all();
    }

    public function codeTaken(int $schoolId, int $academicYearId, string $code): bool
    {
        return $this->plans()->where('school_id', $schoolId)->where('academic_year_id', $academicYearId)->where('code', $code)->exists();
    }

    public function insertPlan(int $schoolId, int $academicYearId, string $code, string $name, int $versionNo, ?int $basedOnPlanId, int $createdBy): int
    {
        return (int) $this->plans()->insertGetId([
            'school_id' => $schoolId,
            'academic_year_id' => $academicYearId,
            'code' => $code,
            'name' => $name,
            'status' => AssessmentPlanStatus::Draft->value,
            'version_no' => $versionNo,
            'based_on_plan_id' => $basedOnPlanId,
            'created_by' => $createdBy,
        ]);
    }

    public function lockPlan(int $planId, int $schoolId): ?AssessmentPlanSnapshot
    {
        $row = $this->plans()->where('id', $planId)->where('school_id', $schoolId)->lockForUpdate()->first(self::PLAN_COLUMNS);

        return $row === null ? null : self::plan($row);
    }

    public function updateSettings(int $planId, ?string $passScore, int $decimals, ?int $maxFailedSubjects, ?string $decisionCap): void
    {
        $this->plans()->where('id', $planId)->update([
            'pass_score' => $passScore,
            'decimals' => $decimals,
            'max_failed_subjects' => $maxFailedSubjects,
            'decision_cap' => $decisionCap,
            'updated_at' => DB::raw('NOW()'),
        ]);
    }

    public function planInUse(int $planId): bool
    {
        $refs = [
            ['grading', 'gradebook_sheets', 'plan_id'],
            ['grading', 'calculation_runs', 'plan_id'],
            ['grading', 'subject_results', 'plan_id'],
            ['exams', 'student_grades', 'assessment_plan_id'],
        ];
        foreach ($refs as [$schema, $table, $column]) {
            if (DB::table(SchemaHelper::qualified($schema, $table))->where($column, $planId)->exists()) {
                return true;
            }
        }

        return false;
    }

    public function usedItemIds(int $planId): array
    {
        $items = $this->itemsTable()->where('plan_id', $planId)->pluck('id')->map(static fn ($v): int => (int) $v)->all();
        if ($items === []) {
            return [];
        }
        $graded = DB::table(SchemaHelper::qualified('exams', 'student_grades'))->whereIn('assessment_item_id', $items)->distinct()->pluck('assessment_item_id');
        $sheets = DB::table(SchemaHelper::qualified('grading', 'gradebook_sheets'))->whereIn('item_id', $items)->distinct()->pluck('item_id');

        return $graded->merge($sheets)->map(static fn ($v): int => (int) $v)->unique()->values()->all();
    }

    public function deletePlan(int $planId): void
    {
        // A later version keeps its own tree; only its link to this one goes.
        $this->plans()->where('based_on_plan_id', $planId)->update(['based_on_plan_id' => null]);
        $this->scopesTable()->where('plan_id', $planId)->delete();
        $this->itemsTable()->where('plan_id', $planId)->delete();
        $this->plans()->where('id', $planId)->delete();
    }

    public function renamePlan(int $planId, string $name, ?string $schemeType = null): void
    {
        $this->plans()->where('id', $planId)->update(['name' => $name, 'scheme_type' => $schemeType, 'updated_at' => DB::raw('NOW()')]);
    }

    public function setStatus(int $planId, AssessmentPlanStatus $status, ?string $effectiveFrom, ?string $effectiveTo): void
    {
        $this->plans()->where('id', $planId)->update([
            'status' => $status->value,
            'effective_from' => $effectiveFrom,
            'effective_to' => $effectiveTo,
            'updated_at' => DB::raw('NOW()'),
        ]);
    }

    public function items(int $planId): array
    {
        return $this->itemsTable()->where('plan_id', $planId)
            ->orderBy('sort_order')->orderBy('id')
            ->get(self::ITEM_COLUMNS)
            ->map(static fn (object $r): PlanItemSnapshot => self::item($r))
            ->all();
    }

    public function insertItem(int $planId, int $schoolId, ?int $parentId, PlanItemFields $fields, int $sortOrder): int
    {
        return (int) $this->itemsTable()->insertGetId(['plan_id' => $planId, 'school_id' => $schoolId, 'parent_id' => $parentId, 'sort_order' => $sortOrder] + self::fieldRow($fields));
    }

    public function updateItem(int $itemId, PlanItemFields $fields): void
    {
        $this->itemsTable()->where('id', $itemId)->update(self::fieldRow($fields) + ['updated_at' => DB::raw('NOW()')]);
    }

    public function setLinks(int $itemId, ?array $sources, bool $isFinal): void
    {
        $this->itemsTable()->where('id', $itemId)->update(['sources' => $sources === null ? null : json_encode(array_values($sources)), 'is_final' => $isFinal, 'updated_at' => DB::raw('NOW()')]);
    }

    public function clearFinal(int $planId, int $exceptItemId): void
    {
        $this->itemsTable()->where('plan_id', $planId)->where('id', '<>', $exceptItemId)->where('is_final', true)->update(['is_final' => false, 'updated_at' => DB::raw('NOW()')]);
    }

    public function pruneSources(int $planId, array $removedIds): void
    {
        $gone = array_map('intval', $removedIds);
        foreach ($this->itemsTable()->where('plan_id', $planId)->whereNotNull('sources')->get(['id', 'sources']) as $row) {
            $list = array_map('intval', (array) json_decode((string) $row->sources, true));
            $kept = array_values(array_diff($list, $gone));
            if ($kept !== $list) {
                $this->itemsTable()->where('id', $row->id)->update(['sources' => $kept === [] ? null : json_encode($kept), 'updated_at' => DB::raw('NOW()')]);
            }
        }
    }

    public function moveItem(int $itemId, ?int $parentId, int $sortOrder): void
    {
        $this->itemsTable()->where('id', $itemId)->update(['parent_id' => $parentId, 'sort_order' => $sortOrder, 'updated_at' => DB::raw('NOW()')]);
    }

    public function deleteItems(int $planId, array $itemIds): void
    {
        if ($itemIds !== []) {
            $this->itemsTable()->where('plan_id', $planId)->whereIn('id', $itemIds)->delete();
        }
    }

    public function scopes(int $planId): array
    {
        return $this->scopesTable()->where('plan_id', $planId)->orderBy('id')
            ->get(['branch_id', 'department_id', 'class_id', 'section_id', 'subject_id'])
            ->map(static fn (object $r): PlanScope => self::scope($r))
            ->all();
    }

    public function replaceScopes(int $planId, int $schoolId, array $scopes): void
    {
        $this->scopesTable()->where('plan_id', $planId)->delete();
        if ($scopes === []) {
            return;
        }
        $this->scopesTable()->insert(array_map(static fn (PlanScope $s): array => [
            'plan_id' => $planId,
            'school_id' => $schoolId,
            'branch_id' => $s->branchId,
            'department_id' => $s->departmentId,
            'class_id' => $s->classId,
            'section_id' => $s->sectionId,
            'subject_id' => $s->subjectId,
        ], $scopes));
    }

    public function scopesBelong(int $schoolId, int $academicYearId, array $scopes): bool
    {
        $ids = static fn (string $field): array => array_values(array_unique(array_filter(array_map(static fn (PlanScope $s): ?int => $s->{$field}, $scopes))));
        $count = static fn (Builder $q, array $wanted): bool => $wanted === [] || $q->whereIn('id', $wanted)->count() === count($wanted);

        $branches = $ids('branchId');
        $departments = $ids('departmentId');
        $classes = $ids('classId');
        $sections = $ids('sectionId');
        $subjects = $ids('subjectId');

        return $count(DB::table(SchemaHelper::qualified('organization', 'branches'))->where('school_id', $schoolId), $branches)
            && $count(DB::table(SchemaHelper::qualified('organization', 'departments'))->where('school_id', $schoolId), $departments)
            && $count(DB::table(SchemaHelper::qualified('enrollment', 'classes'))->where('school_id', $schoolId)->where('academic_year_id', $academicYearId), $classes)
            && ($sections === [] || DB::table(SchemaHelper::qualified('enrollment', 'sections').' as s')
                ->join(SchemaHelper::qualified('enrollment', 'classes').' as c', 'c.id', '=', 's.class_id')
                ->where('c.school_id', $schoolId)->where('c.academic_year_id', $academicYearId)
                ->whereIn('s.id', $sections)->count() === count($sections))
            && $count(DB::table(SchemaHelper::qualified('curriculum', 'subjects')), $subjects);
    }

    public function termBelongs(int $termId, int $academicYearId): bool
    {
        return DB::table(SchemaHelper::qualified('academic', 'terms'))->where('id', $termId)->where('academic_year_id', $academicYearId)->exists();
    }

    public function examTypeBelongs(int $examTypeId, int $schoolId): bool
    {
        return DB::table(SchemaHelper::qualified('exams', 'exam_types'))->where('id', $examTypeId)->where('school_id', $schoolId)->exists();
    }

    public function lockActivePlans(int $schoolId, int $academicYearId): void
    {
        // Serialises activations of one school (also when no active plan exists yet).
        DB::select('SELECT pg_advisory_xact_lock(?, ?)', [7301, $schoolId]);
        $this->plans()->where('school_id', $schoolId)->where('academic_year_id', $academicYearId)
            ->where('status', AssessmentPlanStatus::Active->value)->lockForUpdate()->pluck('id');
    }

    public function activePlanOfCode(int $schoolId, int $academicYearId, string $code): ?AssessmentPlanSnapshot
    {
        $row = $this->plans()->where('school_id', $schoolId)->where('academic_year_id', $academicYearId)
            ->where('code', $code)->where('status', AssessmentPlanStatus::Active->value)->first(self::PLAN_COLUMNS);

        return $row === null ? null : self::plan($row);
    }

    public function draftOfCodeExists(int $schoolId, int $academicYearId, string $code): bool
    {
        return $this->plans()->where('school_id', $schoolId)->where('academic_year_id', $academicYearId)
            ->where('code', $code)->where('status', AssessmentPlanStatus::Draft->value)->exists();
    }

    public function maxVersion(int $schoolId, int $academicYearId, string $code): int
    {
        return (int) $this->plans()->where('school_id', $schoolId)->where('academic_year_id', $academicYearId)
            ->where('code', $code)->max('version_no');
    }

    public function activeScopes(int $schoolId, int $academicYearId, ?string $exceptCode = null): array
    {
        return DB::table(SchemaHelper::qualified('exams', 'assessment_plan_scopes').' as s')
            ->join(SchemaHelper::qualified('exams', 'assessment_plans').' as p', 'p.id', '=', 's.plan_id')
            ->where('p.school_id', $schoolId)->where('p.academic_year_id', $academicYearId)
            ->where('p.status', AssessmentPlanStatus::Active->value)
            ->when($exceptCode !== null, static fn (Builder $q) => $q->where('p.code', '<>', $exceptCode))
            ->orderBy('s.id')
            ->get(['s.plan_id', 's.branch_id', 's.department_id', 's.class_id', 's.section_id', 's.subject_id'])
            ->map(static fn (object $r): array => ['planId' => (int) $r->plan_id, 'scope' => self::scope($r)])
            ->all();
    }

    private function plans(): Builder
    {
        return DB::table(SchemaHelper::qualified('exams', 'assessment_plans'));
    }

    private function itemsTable(): Builder
    {
        return DB::table(SchemaHelper::qualified('exams', 'assessment_plan_items'));
    }

    private function scopesTable(): Builder
    {
        return DB::table(SchemaHelper::qualified('exams', 'assessment_plan_scopes'));
    }

    /** @return array<string, mixed> */
    private static function fieldRow(PlanItemFields $f): array
    {
        return [
            'kind' => $f->kind->value,
            'title' => $f->title,
            'term_id' => $f->termId,
            'exam_type_id' => $f->examTypeId,
            'delivery_mode' => $f->deliveryMode?->value,
            'aggregation' => $f->aggregation?->value,
            'max_score' => $f->maxScore,
            'weight' => $f->weight,
            'title_en' => $f->titleEn,
            'pass_score' => $f->passScore,
            'is_required' => $f->isRequired,
            'component_type' => $f->componentType,
            'function_code' => $f->function?->value,
            'function_arg' => $f->functionArg,
            'evaluation_type' => $f->evaluationType,
            'function_params' => $f->functionParams === null ? null : json_encode($f->functionParams, JSON_UNESCAPED_UNICODE),
            'sources' => $f->sources === null ? null : json_encode(array_values($f->sources)),
            'is_final' => $f->isFinal,
            'abbreviation' => $f->abbreviation,
        ];
    }

    public static function plan(object $r): AssessmentPlanSnapshot
    {
        return new AssessmentPlanSnapshot(
            id: (int) $r->id,
            schoolId: (int) $r->school_id,
            academicYearId: (int) $r->academic_year_id,
            code: (string) $r->code,
            name: (string) $r->name,
            status: AssessmentPlanStatus::from((int) $r->status),
            versionNo: (int) $r->version_no,
            basedOnPlanId: $r->based_on_plan_id === null ? null : (int) $r->based_on_plan_id,
            effectiveFrom: $r->effective_from === null ? null : substr((string) $r->effective_from, 0, 10),
            effectiveTo: $r->effective_to === null ? null : substr((string) $r->effective_to, 0, 10),
            passScore: ($r->pass_score ?? null) === null ? null : bcadd((string) $r->pass_score, '0', 2),
            decimals: (int) ($r->decimals ?? 2),
            maxFailedSubjects: ($r->max_failed_subjects ?? null) === null ? null : (int) $r->max_failed_subjects,
            decisionCap: ($r->decision_cap ?? null) === null ? null : bcadd((string) $r->decision_cap, '0', 2),
            schemeType: $r->scheme_type ?? null,
        );
    }

    public static function item(object $r): PlanItemSnapshot
    {
        return new PlanItemSnapshot(
            id: (int) $r->id,
            planId: (int) $r->plan_id,
            parentId: $r->parent_id === null ? null : (int) $r->parent_id,
            kind: PlanItemKind::from((int) $r->kind),
            title: (string) $r->title,
            termId: $r->term_id === null ? null : (int) $r->term_id,
            examTypeId: $r->exam_type_id === null ? null : (int) $r->exam_type_id,
            deliveryMode: $r->delivery_mode === null ? null : DeliveryMode::from((int) $r->delivery_mode),
            aggregation: $r->aggregation === null ? null : PlanAggregation::from((int) $r->aggregation),
            maxScore: $r->max_score === null ? null : bcadd((string) $r->max_score, '0', 2),
            weight: $r->weight === null ? null : bcadd((string) $r->weight, '0', 2),
            sortOrder: (int) $r->sort_order,
            titleEn: $r->title_en ?? null,
            passScore: ($r->pass_score ?? null) === null ? null : bcadd((string) $r->pass_score, '0', 2),
            isRequired: (bool) ($r->is_required ?? true),
            componentType: ($r->component_type ?? null) === null ? null : (int) $r->component_type,
            function: ($r->function_code ?? null) === null ? null : PlanFunction::tryFrom((string) $r->function_code),
            functionArg: ($r->function_arg ?? null) === null ? null : bcadd((string) $r->function_arg, '0', 2),
            evaluationType: ($r->evaluation_type ?? null) === null ? null : (int) $r->evaluation_type,
            functionParams: ($r->function_params ?? null) === null ? null : (array) json_decode((string) $r->function_params, true),
            sources: ($r->sources ?? null) === null ? null : array_map('intval', (array) json_decode((string) $r->sources, true)),
            isFinal: (bool) ($r->is_final ?? false),
            abbreviation: $r->abbreviation ?? null,
        );
    }

    public static function scope(object $r): PlanScope
    {
        $id = static fn (mixed $v): ?int => $v === null ? null : (int) $v;

        return new PlanScope($id($r->branch_id), $id($r->department_id), $id($r->class_id), $id($r->section_id), $id($r->subject_id));
    }
}
