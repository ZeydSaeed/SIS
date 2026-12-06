<?php

namespace App\Infrastructure\Persistence\Grading;

use App\Application\Grading\Contracts\SectionEntryReadPort;
use App\Database\SchemaHelper;
use App\Domain\Enrollment\ValueObjects\EnrollmentStatus;
use App\Domain\Teachers\ValueObjects\TeachingAssignmentStatus;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The «النتائج» entry sheet's reads (DEC-077): the assessment path of exams.student_grades (assessment_item_id set) —
 * the same rows the gradebook writes and the calculation reads — never the exam path. A fixed number of queries.
 */
final class EloquentSectionEntryReadRepository implements SectionEntryReadPort
{
    /** The calculator's pass rule: the item's own pass score, else the subject's pass percentage of the maximum. */
    private const PASS = 'coalesce(i.pass_score, g.max_score * coalesce(sub.pass_grade, 50) / 100.0)';

    public function marks(int $schoolId, int $academicYearId, int $sectionId, array $itemIds): array
    {
        if ($itemIds === []) {
            return [];
        }

        return array_values($this->current($schoolId, $academicYearId, $itemIds)
            ->join(SchemaHelper::qualified('exams', 'assessment_plan_items').' as i', 'i.id', '=', 'g.assessment_item_id')
            ->join(SchemaHelper::qualified('curriculum', 'subjects').' as sub', 'sub.id', '=', 'g.subject_id')
            ->leftJoin('users as u', 'u.id', '=', 'g.entered_by')
            ->where('en.section_id', $sectionId)
            ->orderBy('g.id')
            ->get([
                'g.enrollment_id', 'g.subject_id', 'sub.name as subject_name', 'g.assessment_item_id', 'g.id', 'g.score', 'g.is_absent',
                'g.is_excused', 'g.max_score', DB::raw(self::PASS.' as pass_score'), 'g.status', 'g.entered_at', 'u.name as entered_by',
            ])
            ->map(static fn (object $r): array => [
                'enrollment_id' => (int) $r->enrollment_id,
                'subject_id' => (int) $r->subject_id,
                'subject_name' => (string) $r->subject_name,
                'item_id' => (int) $r->assessment_item_id,
                'grade_id' => (int) $r->id,
                'max_score' => (string) $r->max_score,
                'pass_score' => (string) $r->pass_score,
                'score' => $r->score !== null ? (string) $r->score : null,
                'is_absent' => (bool) $r->is_absent,
                'is_excused' => (bool) $r->is_excused,
                'status' => (int) $r->status,
                'entered_at' => $r->entered_at !== null ? (string) $r->entered_at : null,
                'entered_by' => $r->entered_by !== null ? (string) $r->entered_by : null,
            ])
            ->all());
    }

    public function sheets(int $schoolId, int $academicYearId, int $sectionId, array $periodIds): array
    {
        if ($periodIds === []) {
            return [];
        }

        return array_values(DB::table(SchemaHelper::qualified('grading', 'gradebook_sheets'))
            ->where('school_id', $schoolId)
            ->where('academic_year_id', $academicYearId)
            ->where('section_id', $sectionId)
            ->whereIn('item_id', $periodIds)
            ->orderBy('id')
            ->get(['id', 'item_id', 'subject_id', 'status', 'lock_version'])
            ->map(static fn (object $r): array => [
                'id' => (int) $r->id,
                'item_id' => (int) $r->item_id,
                'subject_id' => (int) $r->subject_id,
                'status' => (int) $r->status,
                'lock_version' => (int) $r->lock_version,
            ])
            ->all());
    }

    public function itemCounts(int $schoolId, int $academicYearId, array $itemIds): array
    {
        if ($itemIds === []) {
            return [];
        }
        $counts = [];
        $this->current($schoolId, $academicYearId, $itemIds)
            ->groupBy('g.assessment_item_id')
            ->get(['g.assessment_item_id', DB::raw('count(*) as n')])
            ->each(static function (object $r) use (&$counts): void {
                $counts[(int) $r->assessment_item_id] = (int) $r->n;
            });

        return $counts;
    }

    public function summary(int $schoolId, int $academicYearId, array $itemIds): array
    {
        if ($itemIds === []) {
            return [];
        }
        $pass = self::PASS;

        return array_values($this->current($schoolId, $academicYearId, $itemIds)
            ->join(SchemaHelper::qualified('exams', 'assessment_plan_items').' as i', 'i.id', '=', 'g.assessment_item_id')
            ->join(SchemaHelper::qualified('curriculum', 'subjects').' as sub', 'sub.id', '=', 'g.subject_id')
            ->groupBy('g.assessment_item_id', 'en.branch_id', 'en.department_id', 'en.class_id', 'en.section_id', 'g.subject_id', 'sub.name')
            ->get([
                'g.assessment_item_id', 'en.branch_id', 'en.department_id', 'en.class_id', 'en.section_id', 'g.subject_id', 'sub.name as subject_name',
                DB::raw('count(*) filter (where not g.is_absent) as entered'),
                DB::raw('count(*) filter (where g.is_absent) as absent'),
                DB::raw("count(*) filter (where not g.is_absent and g.score >= {$pass}) as passed"),
                DB::raw('coalesce(sum(g.score * 100.0 / nullif(g.max_score, 0)) filter (where not g.is_absent), 0) as percent_sum'),
            ])
            ->map(static fn (object $r): array => [
                'item_id' => (int) $r->assessment_item_id,
                'branch_id' => $r->branch_id !== null ? (int) $r->branch_id : null,
                'department_id' => $r->department_id !== null ? (int) $r->department_id : null,
                'class_id' => (int) $r->class_id,
                'section_id' => (int) $r->section_id,
                'subject_id' => (int) $r->subject_id,
                'subject_name' => (string) $r->subject_name,
                'entered' => (int) $r->entered,
                'absent' => (int) $r->absent,
                'passed' => (int) $r->passed,
                'percent_sum' => round((float) $r->percent_sum, 2),
            ])
            ->all());
    }

    public function history(int $schoolId, int $academicYearId, int $gradeId): ?array
    {
        $grades = SchemaHelper::qualified('exams', 'student_grades');
        $key = DB::table($grades.' as g')
            ->join(SchemaHelper::qualified('enrollment', 'enrollments').' as en', 'en.id', '=', 'g.enrollment_id')
            ->join(SchemaHelper::qualified('students', 'students').' as st', 'st.id', '=', 'en.student_id')
            ->join(SchemaHelper::qualified('curriculum', 'subjects').' as sub', 'sub.id', '=', 'g.subject_id')
            ->join(SchemaHelper::qualified('exams', 'assessment_plan_items').' as i', 'i.id', '=', 'g.assessment_item_id')
            ->where('g.school_id', $schoolId)
            ->where('g.academic_year_id', $academicYearId)
            ->where('g.id', $gradeId)
            ->whereNotNull('g.assessment_item_id')
            ->first(['g.enrollment_id', 'g.subject_id', 'g.assessment_item_id', 'st.full_name', 'sub.name as subject_name', 'i.title', 'i.max_score']);
        if ($key === null) {
            return null;
        }

        $versions = array_values(DB::table($grades.' as g')
            ->leftJoin('users as u', 'u.id', '=', 'g.entered_by')
            ->where('g.school_id', $schoolId)
            ->where('g.academic_year_id', $academicYearId)
            ->where('g.enrollment_id', $key->enrollment_id)
            ->where('g.subject_id', $key->subject_id)
            ->where('g.assessment_item_id', $key->assessment_item_id)
            ->orderBy('g.entered_at')
            ->orderBy('g.id')
            ->get([
                'g.id', 'g.score', 'g.is_absent', 'g.is_excused', 'g.max_score', 'g.status', 'g.is_current', 'g.correction_of_grade_id',
                'g.entry_note', 'u.name as entered_by', 'g.entered_at', 'g.finalized_at', 'g.updated_at',
            ])
            ->map(static fn (object $r): array => [
                'id' => (int) $r->id,
                'score' => $r->score !== null ? (string) $r->score : null,
                'is_absent' => (bool) $r->is_absent,
                'is_excused' => (bool) $r->is_excused,
                'max_score' => (string) $r->max_score,
                'status' => (int) $r->status,
                'is_current' => (bool) $r->is_current,
                'correction_of_grade_id' => $r->correction_of_grade_id !== null ? (int) $r->correction_of_grade_id : null,
                'note' => $r->entry_note !== null ? (string) $r->entry_note : null,
                'entered_by' => $r->entered_by !== null ? (string) $r->entered_by : null,
                'entered_at' => (string) $r->entered_at,
                'finalized_at' => $r->finalized_at !== null ? (string) $r->finalized_at : null,
                'updated_at' => (string) $r->updated_at,
            ])
            ->all());

        return [
            'mark' => [
                'grade_id' => $gradeId,
                'student_name' => (string) $key->full_name,
                'subject_name' => (string) $key->subject_name,
                'item_title' => (string) $key->title,
                'max_score' => (string) $key->max_score,
            ],
            'versions' => $versions,
        ];
    }

    public function places(int $schoolId, int $academicYearId): array
    {
        return array_values(DB::table(SchemaHelper::qualified('enrollment', 'enrollments').' as en')
            ->join(SchemaHelper::qualified('organization', 'branches').' as b', 'b.id', '=', 'en.branch_id')
            ->leftJoin(SchemaHelper::qualified('organization', 'departments').' as d', 'd.id', '=', 'en.department_id')
            ->join(SchemaHelper::qualified('enrollment', 'sections').' as s', 's.id', '=', 'en.section_id')
            ->join(SchemaHelper::qualified('enrollment', 'classes').' as c', 'c.id', '=', 's.class_id')
            ->where('en.school_id', $schoolId)
            ->where('en.academic_year_id', $academicYearId)
            ->where('en.status', EnrollmentStatus::ACTIVE)
            ->whereNull('en.effective_to')
            ->distinct()
            ->orderBy('c.id')
            ->orderBy('s.name')
            ->orderBy('en.branch_id')
            ->get(['en.branch_id', 'b.name as branch', 'en.department_id', 'd.name as department', 'c.id as class_id', 'c.name as class', 's.id as section_id', 's.name as section'])
            ->map(static fn (object $r): array => [
                'branch_id' => (int) $r->branch_id,
                'branch' => (string) $r->branch,
                'department_id' => $r->department_id !== null ? (int) $r->department_id : null,
                'department' => $r->department !== null ? (string) $r->department : null,
                'class_id' => (int) $r->class_id,
                'class' => (string) $r->class,
                'section_id' => (int) $r->section_id,
                'section' => (string) $r->section,
            ])
            ->all());
    }

    public function figures(int $schoolId, int $academicYearId): array
    {
        $results = SchemaHelper::qualified('grading', 'subject_results');
        $enrollments = SchemaHelper::qualified('enrollment', 'enrollments');
        $bind = [$schoolId, $academicYearId, EnrollmentStatus::ACTIVE];
        // The current results of the active students, each as a percentage of its maximum.
        $current = "SELECT r.enrollment_id, r.section_id, e.class_id, r.subject_id, r.status,
                r.final_score * 100.0 / NULLIF(r.max_score, 0) AS pct
            FROM {$results} r JOIN {$enrollments} e ON e.id = r.enrollment_id
            WHERE r.school_id = ? AND r.academic_year_id = ? AND r.is_current AND e.status = ? AND e.effective_to IS NULL";
        $num = static fn (mixed $v): ?float => $v === null ? null : round((float) $v, 2);

        $sections = array_map(static fn (\stdClass $r): array => [
            'section_id' => (int) $r->section_id,
            'students' => (int) $r->students,
            'passed_all' => (int) $r->passed_all,
            'failed' => (int) $r->failed,
            'exempt' => (int) $r->exempt,
            'incomplete' => (int) $r->incomplete,
            'failed_two' => (int) $r->failed_two,
            'mean' => $num($r->mean),
        ], DB::select("WITH c AS ({$current}),
            s AS (SELECT enrollment_id, section_id,
                    COUNT(*) FILTER (WHERE status = 2) AS failed_n,
                    COUNT(*) FILTER (WHERE status IN (4, 5)) AS incomplete_n,
                    COUNT(*) FILTER (WHERE status = 3) AS exempt_n,
                    AVG(pct) FILTER (WHERE status IN (1, 2)) AS mean
                FROM c GROUP BY enrollment_id, section_id)
            SELECT section_id, COUNT(*) AS students,
                COUNT(*) FILTER (WHERE failed_n = 0 AND incomplete_n = 0) AS passed_all,
                COUNT(*) FILTER (WHERE failed_n > 0) AS failed,
                COUNT(*) FILTER (WHERE exempt_n > 0) AS exempt,
                COUNT(*) FILTER (WHERE incomplete_n > 0) AS incomplete,
                COUNT(*) FILTER (WHERE failed_n >= 2) AS failed_two,
                AVG(mean) AS mean
            FROM s GROUP BY section_id ORDER BY section_id", $bind));

        $subjects = array_map(static fn (\stdClass $r): array => [
            'class_id' => (int) $r->class_id,
            'subject_id' => (int) $r->subject_id,
            'results' => (int) $r->results,
            'passed' => (int) $r->passed,
            'failed' => (int) $r->failed,
            'absent' => (int) $r->absent,
            'exempt' => (int) $r->exempt,
            'mean' => $num($r->mean),
            'highest' => $num($r->highest),
            'lowest' => $num($r->lowest),
        ], DB::select("WITH c AS ({$current})
            SELECT class_id, subject_id, COUNT(*) AS results,
                COUNT(*) FILTER (WHERE status = 1) AS passed, COUNT(*) FILTER (WHERE status = 2) AS failed,
                COUNT(*) FILTER (WHERE status = 5) AS absent, COUNT(*) FILTER (WHERE status = 3) AS exempt,
                AVG(pct) FILTER (WHERE status IN (1, 2)) AS mean,
                MAX(pct) FILTER (WHERE status IN (1, 2)) AS highest, MIN(pct) FILTER (WHERE status IN (1, 2)) AS lowest
            FROM c GROUP BY class_id, subject_id ORDER BY class_id, subject_id", $bind));

        $marks = array_values(DB::table(SchemaHelper::qualified('exams', 'student_grades').' as g')
            ->join($enrollments.' as en', 'en.id', '=', 'g.enrollment_id')
            ->join(SchemaHelper::qualified('curriculum', 'subjects').' as sub', 'sub.id', '=', 'g.subject_id')
            ->where('g.school_id', $schoolId)->where('g.academic_year_id', $academicYearId)
            ->where('g.is_current', true)->whereNotNull('g.assessment_item_id')
            ->where('en.status', EnrollmentStatus::ACTIVE)->whereNull('en.effective_to')
            ->groupBy('g.subject_id', 'sub.name', 'en.section_id')
            ->orderBy('sub.name')->orderBy('en.section_id')
            ->get(['g.subject_id', 'sub.name as subject', 'en.section_id', DB::raw('count(*) as marks'), DB::raw('count(distinct g.enrollment_id) as students')])
            ->map(static fn (object $r): array => [
                'subject_id' => (int) $r->subject_id, 'subject' => (string) $r->subject, 'section_id' => (int) $r->section_id, 'marks' => (int) $r->marks, 'students' => (int) $r->students,
            ])
            ->all());

        // The current marks each teacher entered (the teacher's user is who typed them).
        $teachers = [];
        DB::table(SchemaHelper::qualified('exams', 'student_grades').' as g')
            ->join(SchemaHelper::qualified('teachers', 'teachers').' as t', 't.user_id', '=', 'g.entered_by')
            ->where('g.school_id', $schoolId)->where('g.academic_year_id', $academicYearId)
            ->where('g.is_current', true)->whereNotNull('g.assessment_item_id')
            ->groupBy('t.id')
            ->get(['t.id', DB::raw('count(*) as marks')])
            ->each(static function (object $r) use (&$teachers): void {
                $teachers[(int) $r->id] = (int) $r->marks;
            });

        return ['sections' => array_values($sections), 'subjects' => array_values($subjects), 'marks' => $marks, 'teachers' => $teachers];
    }

    public function assignments(int $schoolId, int $academicYearId): array
    {
        $today = date('Y-m-d');

        return array_values(DB::table(SchemaHelper::qualified('teachers', 'teaching_assignments').' as ta')
            ->join(SchemaHelper::qualified('teachers', 'teachers').' as t', 't.id', '=', 'ta.teacher_id')
            ->join(SchemaHelper::qualified('curriculum', 'subjects').' as sub', 'sub.id', '=', 'ta.subject_id')
            ->where('ta.school_id', $schoolId)
            ->where('ta.academic_year_id', $academicYearId)
            ->where('ta.status', TeachingAssignmentStatus::Active)
            ->where('ta.effective_from', '<=', $today)
            ->where(static fn ($q) => $q->whereNull('ta.effective_to')->orWhere('ta.effective_to', '>=', $today))
            ->orderBy('t.full_name')
            ->orderBy('sub.name')
            ->orderBy('ta.id')
            ->get(['ta.teacher_id', 't.full_name', 't.user_id', 'ta.subject_id', 'sub.name as subject', 'ta.branch_id', 'ta.department_id',
                'ta.class_id', 'ta.section_id', 'ta.subject_type', 'ta.role'])
            ->map(static fn (object $r): array => [
                'teacher_id' => (int) $r->teacher_id,
                'teacher' => (string) $r->full_name,
                'user_id' => $r->user_id !== null ? (int) $r->user_id : null,
                'subject_id' => (int) $r->subject_id,
                'subject' => (string) $r->subject,
                'branch_id' => (int) $r->branch_id,
                'department_id' => $r->department_id !== null ? (int) $r->department_id : null,
                'class_id' => $r->class_id !== null ? (int) $r->class_id : null,
                'section_id' => $r->section_id !== null ? (int) $r->section_id : null,
                'part' => $r->subject_type !== null ? (int) $r->subject_type : null,
                'role' => (int) $r->role,
            ])
            ->all());
    }

    /**
     * The current assessment-path marks of the year's active students in the given items.
     *
     * @param  list<int>  $itemIds
     */
    private function current(int $schoolId, int $academicYearId, array $itemIds): Builder
    {
        return DB::table(SchemaHelper::qualified('exams', 'student_grades').' as g')
            ->join(SchemaHelper::qualified('enrollment', 'enrollments').' as en', 'en.id', '=', 'g.enrollment_id')
            ->where('g.school_id', $schoolId)
            ->where('g.academic_year_id', $academicYearId)
            ->where('g.is_current', true)
            ->whereIn('g.assessment_item_id', $itemIds)
            ->where('en.status', EnrollmentStatus::ACTIVE)
            ->whereNull('en.effective_to');
    }
}
