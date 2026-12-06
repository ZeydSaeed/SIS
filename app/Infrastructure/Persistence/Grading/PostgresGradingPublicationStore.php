<?php

namespace App\Infrastructure\Persistence\Grading;

use App\Application\Grading\Contracts\GradingPublicationStorePort;
use App\Database\SchemaHelper;
use App\Domain\Enrollment\ValueObjects\EnrollmentStatus;
use App\Domain\Exams\ValueObjects\AssessmentPlanStatus;
use App\Domain\Exams\ValueObjects\PlanItemKind;
use App\Domain\Grading\Exceptions\GradingException;
use App\Domain\Grading\ValueObjects\GradebookSheetStatus;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/** «نظام الدرجات» → results.result_publications (kind `grading`, DEC-077 phase 4). */
final class PostgresGradingPublicationStore implements GradingPublicationStorePort
{
    /** Snapshot entries whose result was recalculated since publishing (not shown to the students until republished). */
    private const DRIFTED = <<<'SQL'
        (SELECT COUNT(*) FROM jsonb_array_elements(p.published_snapshot) el
            WHERE NOT EXISTS (SELECT 1 FROM grading.subject_results r WHERE r.id = (el->>'result_id')::bigint AND r.is_current)) AS drifted
        SQL;

    public function unfinishedSheets(int $schoolId, int $academicYearId, int $sectionId, ?int $periodId): int
    {
        return DB::table(SchemaHelper::qualified('grading', 'gradebook_sheets'))
            ->where('school_id', $schoolId)->where('academic_year_id', $academicYearId)->where('section_id', $sectionId)
            ->when($periodId !== null, static fn ($q) => $q->where('item_id', $periodId))
            ->whereNotIn('status', [GradebookSheetStatus::Approved->value, GradebookSheetStatus::Locked->value])
            ->count();
    }

    public function lockCurrentResults(int $schoolId, int $academicYearId, int $sectionId): array
    {
        return array_values($this->results($schoolId, $academicYearId, $sectionId)
            ->orderBy('r.enrollment_id')->orderBy('r.subject_id')
            ->sharedLock()
            ->get(['r.id', 'r.enrollment_id', 'r.subject_id', 'r.final_score', 'r.max_score', 'r.status', 'r.trace'])
            ->map(static fn (object $r): array => [
                'result_id' => (int) $r->id,
                'enrollment_id' => (int) $r->enrollment_id,
                'subject_id' => (int) $r->subject_id,
                'final_score' => (string) $r->final_score,
                'max_score' => (string) $r->max_score,
                'status' => (int) $r->status,
                'trace' => (string) $r->trace,
            ])
            ->all());
    }

    public function studentsWithoutResults(int $schoolId, int $academicYearId, int $sectionId): int
    {
        $results = SchemaHelper::qualified('grading', 'subject_results');

        return $this->activeStudents($schoolId, $academicYearId, $sectionId)
            ->whereNotExists(static fn ($q) => $q->selectRaw('1')->from($results.' as r')
                ->whereColumn('r.enrollment_id', 'e.id')->where('r.is_current', true))
            ->count();
    }

    public function staleResults(int $schoolId, int $academicYearId, int $sectionId): int
    {
        $grades = SchemaHelper::qualified('exams', 'student_grades');

        // A mark of the result's student and subject entered (or voided) after the result was calculated.
        return $this->results($schoolId, $academicYearId, $sectionId)
            ->whereExists(static fn ($q) => $q->selectRaw('1')->from($grades.' as g')
                ->whereColumn('g.enrollment_id', 'r.enrollment_id')->whereColumn('g.subject_id', 'r.subject_id')
                ->where('g.academic_year_id', $academicYearId)->whereNotNull('g.assessment_item_id')
                ->where(static fn ($w) => $w->whereColumn('g.entered_at', '>', 'r.calculated_at')->orWhereColumn('g.updated_at', '>', 'r.calculated_at')))
            ->count();
    }

    public function classOf(int $schoolId, int $academicYearId, int $sectionId): ?int
    {
        $id = DB::table(SchemaHelper::qualified('enrollment', 'sections').' as s')
            ->join(SchemaHelper::qualified('enrollment', 'classes').' as c', 'c.id', '=', 's.class_id')
            ->where('s.id', $sectionId)->where('c.school_id', $schoolId)->where('c.academic_year_id', $academicYearId)
            ->value('c.id');

        return $id === null ? null : (int) $id;
    }

    public function activePublication(int $schoolId, int $academicYearId, int $sectionId, ?int $periodId): ?int
    {
        $id = $this->publicationsTable()
            ->where('school_id', $schoolId)->where('academic_year_id', $academicYearId)->where('section_id', $sectionId)
            ->where('kind', 'grading')->where('status', 'published')
            ->when($periodId === null, static fn ($q) => $q->whereNull('assessment_item_id'), static fn ($q) => $q->where('assessment_item_id', $periodId))
            ->value('id');

        return $id === null ? null : (int) $id;
    }

    public function insert(int $schoolId, int $academicYearId, int $classId, int $sectionId, ?int $periodId, array $snapshot, string $fingerprint, int $actorUserId): int
    {
        try {
            return (int) $this->publicationsTable()->insertGetId([
                'school_id' => $schoolId,
                'academic_year_id' => $academicYearId,
                'class_id' => $classId,
                'section_id' => $sectionId,
                'kind' => 'grading',
                'assessment_item_id' => $periodId,
                'participant_count' => count(array_unique(array_column($snapshot, 'enrollment_id'))),
                'source_fingerprint' => $fingerprint,
                'published_snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR),
                'published_by' => $actorUserId,
            ]);
        } catch (UniqueConstraintViolationException) {
            // Two requests passed the overlap check together; the partial unique index admitted only one.
            throw GradingException::alreadyPublished();
        }
    }

    public function publications(int $schoolId, int $academicYearId): array
    {
        return array_values(DB::table(SchemaHelper::qualified('results', 'result_publications').' as p')
            ->join(SchemaHelper::qualified('enrollment', 'sections').' as s', 's.id', '=', 'p.section_id')
            ->join(SchemaHelper::qualified('enrollment', 'classes').' as c', 'c.id', '=', 'p.class_id')
            ->leftJoin(SchemaHelper::qualified('exams', 'assessment_plan_items').' as i', 'i.id', '=', 'p.assessment_item_id')
            ->leftJoin('users as pb', 'pb.id', '=', 'p.published_by')
            ->leftJoin('users as wb', 'wb.id', '=', 'p.withdrawn_by')
            ->where('p.school_id', $schoolId)->where('p.academic_year_id', $academicYearId)->where('p.kind', 'grading')
            ->orderByDesc('p.id')
            ->get([
                'p.id', 'p.section_id', 'c.name as class_name', 's.name as section_name', 'p.assessment_item_id', 'i.title as period',
                'p.status', 'p.participant_count', 'p.published_at', 'pb.name as published_by', 'p.withdrawn_at', 'wb.name as withdrawn_by',
                'p.withdraw_reason',
                // Results recalculated since publishing (the students keep seeing nothing for them until republished).
                DB::raw(self::DRIFTED),
            ])
            ->map(static fn (object $r): array => [
                'id' => (int) $r->id,
                'section_id' => (int) $r->section_id,
                'class_name' => (string) $r->class_name,
                'section_name' => (string) $r->section_name,
                'period_id' => $r->assessment_item_id !== null ? (int) $r->assessment_item_id : null,
                'period' => $r->period !== null ? (string) $r->period : null,
                'status' => (string) $r->status,
                'students' => (int) $r->participant_count,
                'published_at' => (string) $r->published_at,
                'published_by' => $r->published_by !== null ? (string) $r->published_by : null,
                'withdrawn_at' => $r->withdrawn_at !== null ? (string) $r->withdrawn_at : null,
                'withdrawn_by' => $r->withdrawn_by !== null ? (string) $r->withdrawn_by : null,
                'withdraw_reason' => $r->withdraw_reason !== null ? (string) $r->withdraw_reason : null,
                'drifted' => (int) $r->drifted,
            ])
            ->all());
    }

    public function readiness(int $schoolId, int $academicYearId): array
    {
        $grades = SchemaHelper::qualified('exams', 'student_grades');
        $rows = DB::select('
            WITH st AS (
                SELECT e.id, e.section_id FROM '.SchemaHelper::qualified('enrollment', 'enrollments')." e
                WHERE e.school_id = ? AND e.academic_year_id = ? AND e.status = ? AND e.effective_to IS NULL AND e.section_id IS NOT NULL),
            res AS (
                SELECT r.enrollment_id, r.section_id,
                    EXISTS (SELECT 1 FROM {$grades} g WHERE g.enrollment_id = r.enrollment_id AND g.subject_id = r.subject_id
                        AND g.academic_year_id = r.academic_year_id AND g.assessment_item_id IS NOT NULL
                        AND (g.entered_at > r.calculated_at OR g.updated_at > r.calculated_at)) AS stale
                FROM ".SchemaHelper::qualified('grading', 'subject_results').' r
                JOIN st ON st.id = r.enrollment_id
                WHERE r.school_id = ? AND r.academic_year_id = ? AND r.is_current)
            SELECT s.id AS section_id, c.id AS class_id, c.name AS class_name, s.name AS section_name,
                (SELECT COUNT(*) FROM st WHERE st.section_id = s.id) AS students,
                (SELECT COUNT(*) FROM res WHERE res.section_id = s.id) AS results,
                (SELECT COUNT(*) FROM '.SchemaHelper::qualified('grading', 'gradebook_sheets').' gs
                    WHERE gs.school_id = ? AND gs.academic_year_id = ? AND gs.section_id = s.id AND gs.status NOT IN (?, ?)) AS unfinished,
                (SELECT COUNT(*) FROM st WHERE st.section_id = s.id AND NOT EXISTS (SELECT 1 FROM res WHERE res.enrollment_id = st.id)) AS without_results,
                (SELECT COUNT(*) FROM res WHERE res.section_id = s.id AND res.stale) AS stale
            FROM '.SchemaHelper::qualified('enrollment', 'sections').' s
            JOIN '.SchemaHelper::qualified('enrollment', 'classes').' c ON c.id = s.class_id
            WHERE c.school_id = ? AND c.academic_year_id = ? AND EXISTS (SELECT 1 FROM st WHERE st.section_id = s.id)
            ORDER BY c.id, s.name', [
            $schoolId, $academicYearId, EnrollmentStatus::ACTIVE, $schoolId, $academicYearId,
            $schoolId, $academicYearId, GradebookSheetStatus::Approved->value, GradebookSheetStatus::Locked->value,
            $schoolId, $academicYearId,
        ]);

        return array_values(array_map(static fn (\stdClass $r): array => [
            'section_id' => (int) $r->section_id,
            'class_id' => (int) $r->class_id,
            'class_name' => (string) $r->class_name,
            'section_name' => (string) $r->section_name,
            'students' => (int) $r->students,
            'results' => (int) $r->results,
            'unfinished' => (int) $r->unfinished,
            'without_results' => (int) $r->without_results,
            'stale' => (int) $r->stale,
        ], $rows));
    }

    public function periods(int $schoolId, int $academicYearId): array
    {
        return array_values(DB::table(SchemaHelper::qualified('exams', 'assessment_plan_items').' as i')
            ->join(SchemaHelper::qualified('exams', 'assessment_plans').' as p', 'p.id', '=', 'i.plan_id')
            ->where('p.school_id', $schoolId)->where('p.academic_year_id', $academicYearId)
            ->where('p.status', AssessmentPlanStatus::Active->value)
            ->where('i.kind', PlanItemKind::Exam->value)
            ->orderBy('p.id')->orderBy('i.sort_order')->orderBy('i.id')
            ->get(['i.id', 'i.title', 'p.name as plan'])
            ->map(static fn (object $r): array => ['id' => (int) $r->id, 'title' => (string) $r->title, 'plan' => (string) $r->plan])
            ->all());
    }

    private function results(int $schoolId, int $academicYearId, int $sectionId): Builder
    {
        return DB::table(SchemaHelper::qualified('grading', 'subject_results').' as r')
            ->join(SchemaHelper::qualified('enrollment', 'enrollments').' as e', 'e.id', '=', 'r.enrollment_id')
            ->where('r.school_id', $schoolId)->where('r.academic_year_id', $academicYearId)->where('r.section_id', $sectionId)
            ->where('r.is_current', true)
            ->where('e.status', EnrollmentStatus::ACTIVE)->whereNull('e.effective_to');
    }

    private function activeStudents(int $schoolId, int $academicYearId, int $sectionId): Builder
    {
        return DB::table(SchemaHelper::qualified('enrollment', 'enrollments').' as e')
            ->where('e.school_id', $schoolId)->where('e.academic_year_id', $academicYearId)->where('e.section_id', $sectionId)
            ->where('e.status', EnrollmentStatus::ACTIVE)->whereNull('e.effective_to');
    }

    private function publicationsTable(): Builder
    {
        return DB::table(SchemaHelper::qualified('results', 'result_publications'));
    }
}
