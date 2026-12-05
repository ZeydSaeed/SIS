<?php

namespace App\Infrastructure\Persistence\Exams;

use App\Application\Exams\Contracts\AssessmentPlanReadRepositoryInterface;
use App\Database\SchemaHelper;
use App\Domain\Exams\Data\AssessmentPlanSnapshot;
use App\Domain\Exams\ValueObjects\AssessmentPlanStatus;
use App\Domain\Exams\ValueObjects\PlanItemKind;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class EloquentAssessmentPlanReadRepository implements AssessmentPlanReadRepositoryInterface
{
    /** scope filter key → column of exams.assessment_plan_scopes */
    private const SCOPE_COLUMNS = ['branch' => 'branch_id', 'department' => 'department_id', 'class' => 'class_id', 'section' => 'section_id', 'subject' => 'subject_id'];

    public function page(int $schoolId, int $academicYearId, ?int $status, array $where, int $page, int $perPage): array
    {
        $plans = SchemaHelper::qualified('exams', 'assessment_plans');
        $items = SchemaHelper::qualified('exams', 'assessment_plan_items');
        $scopes = SchemaHelper::qualified('exams', 'assessment_plan_scopes');

        $base = DB::table($plans.' as p')
            ->where('p.school_id', $schoolId)
            ->where('p.academic_year_id', $academicYearId)
            ->when($status !== null, static fn (Builder $q) => $q->where('p.status', $status))
            // The side panel (owner's request, 2026-12-05): states, schemes and entry periods, each one or several.
            ->when(($where['status'] ?? []) !== [], static fn (Builder $q) => $q->whereIn('p.status', $where['status']))
            ->when(($where['plan'] ?? []) !== [], static fn (Builder $q) => $q->whereIn('p.id', $where['plan']))
            ->when(($where['period'] ?? []) !== [], static fn (Builder $q) => $q->whereExists(static fn (Builder $w) => $w->from($items.' as pi')
                ->whereColumn('pi.plan_id', 'p.id')->whereIn('pi.title', DB::table($items)->whereIn('id', $where['period'])->select('title'))));

        // By scope (owner's request, 2026-12-04): a scheme shows only when one of its scope rules names every chosen
        // place itself — «الفرع: التجاري» for التجاري; a whole-school scheme shows under «كل المدرسة» only.
        $chosen = array_filter(array_map(static fn (string $key): array => $where[$key] ?? [], array_combine(array_keys(self::SCOPE_COLUMNS), array_keys(self::SCOPE_COLUMNS))));
        if ($chosen !== []) {
            $base->whereExists(static function (Builder $q) use ($scopes, $chosen): void {
                $q->from($scopes.' as s')->whereColumn('s.plan_id', 'p.id');
                foreach ($chosen as $key => $ids) {
                    $q->whereIn('s.'.self::SCOPE_COLUMNS[$key], $ids);
                }
            });
        }

        // «كل المدرسة»: schemes with a rule for the whole school (every field empty).
        if (($where['school'] ?? false) === true) {
            $base->whereExists(static fn (Builder $q) => $q->from($scopes.' as s')->whereColumn('s.plan_id', 'p.id')
                ->whereNull('s.branch_id')->whereNull('s.department_id')->whereNull('s.class_id')->whereNull('s.section_id')->whereNull('s.subject_id'));
        }

        $total = (clone $base)->count();
        $rows = $base
            ->select(['p.id', 'p.code', 'p.name', 'p.status', 'p.version_no', 'p.effective_from', 'p.effective_to', 'p.updated_at', 'p.pass_score', 'p.decimals', 'p.max_failed_subjects', 'p.decision_cap', 'p.scheme_type', 'p.academic_year_id'])
            ->selectSub(DB::table($items.' as i')->whereColumn('i.plan_id', 'p.id')->selectRaw('count(*)'), 'items')
            ->selectSub(DB::table($items.' as i')->whereColumn('i.plan_id', 'p.id')->where('i.kind', PlanItemKind::Exam->value)->selectRaw('count(*)'), 'exams')
            ->selectSub(DB::table($scopes.' as s')->whereColumn('s.plan_id', 'p.id')->selectRaw('count(*)'), 'scopes')
            ->orderByDesc('p.updated_at')->orderByDesc('p.id')
            ->forPage($page, $perPage)
            ->get()
            ->map(static fn (object $r): array => [
                'id' => (int) $r->id,
                'code' => (string) $r->code,
                'name' => (string) $r->name,
                'status' => (int) $r->status,
                'version_no' => (int) $r->version_no,
                'effective_from' => $r->effective_from === null ? null : substr((string) $r->effective_from, 0, 10),
                'effective_to' => $r->effective_to === null ? null : substr((string) $r->effective_to, 0, 10),
                'items' => (int) $r->items,
                'exams' => (int) $r->exams,
                'scopes' => (int) $r->scopes,
                'updated_at' => (string) $r->updated_at,
                'pass_score' => ($r->pass_score ?? null) === null ? null : (string) $r->pass_score,
                'decimals' => (int) ($r->decimals ?? 2),
                'max_failed_subjects' => ($r->max_failed_subjects ?? null) === null ? null : (int) $r->max_failed_subjects,
                'decision_cap' => ($r->decision_cap ?? null) === null ? null : (string) $r->decision_cap,
                'scheme_type' => $r->scheme_type ?? null,
            ])
            ->all();

        // Each scheme's scope rules, so the list can name them and a form can show them.
        $ids = array_map(static fn (array $r): int => $r['id'], $rows);
        $byPlan = [];
        if ($ids !== []) {
            foreach (DB::table($scopes)->whereIn('plan_id', $ids)->orderBy('id')->get(['plan_id', 'branch_id', 'department_id', 'class_id', 'section_id', 'subject_id']) as $s) {
                $byPlan[(int) $s->plan_id][] = [
                    'branch_id' => $s->branch_id === null ? null : (int) $s->branch_id,
                    'department_id' => $s->department_id === null ? null : (int) $s->department_id,
                    'class_id' => $s->class_id === null ? null : (int) $s->class_id,
                    'section_id' => $s->section_id === null ? null : (int) $s->section_id,
                    'subject_id' => $s->subject_id === null ? null : (int) $s->subject_id,
                ];
            }
        }
        $rows = array_map(static fn (array $r): array => $r + ['scope_list' => $byPlan[$r['id']] ?? []], $rows);

        return ['rows' => $rows, 'total' => $total];
    }

    public function find(int $planId, int $schoolId): ?AssessmentPlanSnapshot
    {
        $row = DB::table(SchemaHelper::qualified('exams', 'assessment_plans'))
            ->where('id', $planId)->where('school_id', $schoolId)
            ->first(['id', 'school_id', 'academic_year_id', 'code', 'name', 'status', 'version_no', 'based_on_plan_id', 'effective_from', 'effective_to', 'pass_score', 'decimals', 'max_failed_subjects', 'decision_cap', 'scheme_type']);

        return $row === null ? null : EloquentAssessmentPlanRepository::plan($row);
    }

    public function counts(int $schoolId, int $academicYearId): array
    {
        $byStatus = DB::table(SchemaHelper::qualified('exams', 'assessment_plans'))
            ->where('school_id', $schoolId)->where('academic_year_id', $academicYearId)
            ->groupBy('status')->selectRaw('status, count(*) as n')
            ->pluck('n', 'status');

        return [
            'draft' => (int) ($byStatus[AssessmentPlanStatus::Draft->value] ?? 0),
            'active' => (int) ($byStatus[AssessmentPlanStatus::Active->value] ?? 0),
            'retired' => (int) ($byStatus[AssessmentPlanStatus::Retired->value] ?? 0),
        ];
    }

    public function terms(int $academicYearId): array
    {
        return DB::table(SchemaHelper::qualified('academic', 'terms'))
            ->where('academic_year_id', $academicYearId)->where('status', 1)
            ->orderBy('term_order')->orderBy('id')
            ->get(['id', 'name', 'term_order'])
            ->map(static fn (object $r): array => ['id' => (int) $r->id, 'name' => (string) $r->name, 'order' => (int) $r->term_order])
            ->all();
    }

    public function subjects(): array
    {
        return DB::table(SchemaHelper::qualified('curriculum', 'subjects'))
            ->where('status', 1)
            ->orderBy('name')->orderBy('id')
            ->get(['id', 'code', 'name'])
            ->map(static fn (object $r): array => ['id' => (int) $r->id, 'code' => (string) $r->code, 'name' => (string) $r->name])
            ->all();
    }

    public function plansOfYear(int $schoolId, int $academicYearId): array
    {
        return DB::table(SchemaHelper::qualified('exams', 'assessment_plans'))
            ->where('school_id', $schoolId)->where('academic_year_id', $academicYearId)
            ->orderBy('code')->orderByDesc('version_no')
            ->limit(500)
            ->get(['id', 'code', 'name', 'version_no', 'status'])
            ->map(static fn (object $r): array => [
                'id' => (int) $r->id,
                'code' => (string) $r->code,
                'name' => (string) $r->name,
                'version_no' => (int) $r->version_no,
                'status' => (int) $r->status,
            ])
            ->all();
    }

    public function shellCounts(int $schoolId, ?int $academicYearId): array
    {
        $types = DB::table(SchemaHelper::qualified('exams', 'exam_types'))->where('school_id', $schoolId)->count();
        if ($academicYearId === null) {
            return ['exams' => 0, 'types' => $types, 'plans' => 0, 'active_plans' => 0];
        }
        $plans = $this->counts($schoolId, $academicYearId);

        return [
            'exams' => DB::table(SchemaHelper::qualified('exams', 'exams'))->where('school_id', $schoolId)->where('academic_year_id', $academicYearId)->count(),
            'types' => $types,
            'plans' => $plans['draft'] + $plans['active'] + $plans['retired'],
            'active_plans' => $plans['active'],
        ];
    }

    public function activeCandidates(int $schoolId, int $academicYearId): array
    {
        return DB::table(SchemaHelper::qualified('exams', 'assessment_plan_scopes').' as s')
            ->join(SchemaHelper::qualified('exams', 'assessment_plans').' as p', 'p.id', '=', 's.plan_id')
            ->where('p.school_id', $schoolId)->where('p.academic_year_id', $academicYearId)
            ->where('p.status', AssessmentPlanStatus::Active->value)
            ->orderBy('s.id')
            ->get(['s.plan_id', 's.branch_id', 's.department_id', 's.class_id', 's.section_id', 's.subject_id'])
            ->map(static fn (object $r): array => ['planId' => (int) $r->plan_id, 'scope' => EloquentAssessmentPlanRepository::scope($r)])
            ->all();
    }
}
