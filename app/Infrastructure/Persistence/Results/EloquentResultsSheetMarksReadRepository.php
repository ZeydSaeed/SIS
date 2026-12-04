<?php

namespace App\Infrastructure\Persistence\Results;

use App\Application\Results\Contracts\ResultsSheetMarksReadRepositoryInterface;
use App\Database\SchemaHelper;
use App\Domain\Enrollment\ValueObjects\EnrollmentStatus;
use App\Domain\Exams\Events\StudentGradeCorrected;
use App\Domain\Exams\Events\StudentGradeVoided;
use App\Domain\Exams\ValueObjects\ExamEnrollmentStatus;
use App\Domain\Exams\ValueObjects\ExamSessionStatus;
use App\Domain\Exams\ValueObjects\ExamStatus;
use Illuminate\Support\Facades\DB;

/**
 * The «النتائج» sheet's marks — the same tables, joins and status rules as the grade-entry sheet
 * (`EloquentGradeEntrySheetReadRepository`), narrowed to one section and one exam. Every query is bounded by the
 * school (and, for the outbox payloads, by the school id they carry); a fixed number of queries per call.
 */
final class EloquentResultsSheetMarksReadRepository implements ResultsSheetMarksReadRepositoryInterface
{
    public function exams(int $schoolId, int $academicYearId, int $sectionId): array
    {
        return DB::table(SchemaHelper::qualified('exams', 'exams').' as ex')
            ->join(SchemaHelper::qualified('exams', 'exam_sessions').' as es', 'es.exam_id', '=', 'ex.id')
            ->join(SchemaHelper::qualified('exams', 'exam_enrollments').' as ee', 'ee.exam_session_id', '=', 'es.id')
            ->join(SchemaHelper::qualified('enrollment', 'enrollments').' as en', 'en.id', '=', 'ee.enrollment_id')
            ->where('ex.school_id', $schoolId)
            ->where('ex.academic_year_id', $academicYearId)
            ->where('ex.status', '<>', ExamStatus::Cancelled->value)
            ->where('es.status', '<>', ExamSessionStatus::Cancelled->value)
            ->whereIn('ee.status', $this->activeSeats())
            ->where('en.section_id', $sectionId)
            ->groupBy('ex.id', 'ex.name', 'ex.start_date')
            ->orderBy('ex.start_date')
            ->orderBy('ex.id')
            ->get(['ex.id', 'ex.name'])
            ->map(static fn (object $r): array => ['id' => (int) $r->id, 'name' => (string) $r->name])
            ->all();
    }

    public function marks(int $schoolId, int $academicYearId, array $examIds, int $sectionId): array
    {
        return DB::table(SchemaHelper::qualified('exams', 'exam_enrollments').' as ee')
            ->join(SchemaHelper::qualified('exams', 'exam_sessions').' as es', 'es.id', '=', 'ee.exam_session_id')
            ->join(SchemaHelper::qualified('exams', 'exams').' as ex', 'ex.id', '=', 'es.exam_id')
            ->join(SchemaHelper::qualified('enrollment', 'enrollments').' as en', 'en.id', '=', 'ee.enrollment_id')
            ->join(SchemaHelper::qualified('curriculum', 'subjects').' as sub', 'sub.id', '=', 'es.subject_id')
            ->leftJoin(SchemaHelper::qualified('exams', 'student_grades').' as g', function ($join): void {
                $join->on('g.exam_enrollment_id', '=', 'ee.id')
                    ->on('g.academic_year_id', '=', 'ex.academic_year_id')
                    ->where('g.is_current', true);
            })
            ->leftJoin('users as u', 'u.id', '=', 'g.entered_by')
            ->where('ee.school_id', $schoolId)
            ->whereIn('ex.id', $examIds === [] ? [0] : $examIds)
            ->where('ex.academic_year_id', $academicYearId)
            ->where('ex.status', '<>', ExamStatus::Cancelled->value)
            ->where('es.status', '<>', ExamSessionStatus::Cancelled->value)
            ->whereIn('ee.status', $this->activeSeats())
            ->where('en.section_id', $sectionId)
            ->orderBy('es.id')
            ->get([
                'es.id as session_id', 'ex.exam_type_id', 'es.subject_id', 'sub.name as subject_name', 'es.max_grade', 'es.pass_grade', 'es.status as session_status',
                'ee.id as exam_enrollment_id', 'ee.enrollment_id',
                'g.id as grade_id', 'g.score', 'g.is_absent', 'g.status as grade_status', 'g.entered_at', 'u.name as entered_by',
            ])
            ->map(static fn (object $r): array => [
                'session_id' => (int) $r->session_id,
                'exam_type_id' => (int) $r->exam_type_id,
                'subject_id' => (int) $r->subject_id,
                'subject_name' => (string) $r->subject_name,
                'max_grade' => (int) $r->max_grade,
                'pass_grade' => (int) $r->pass_grade,
                'session_status' => (int) $r->session_status,
                'exam_enrollment_id' => (int) $r->exam_enrollment_id,
                'enrollment_id' => (int) $r->enrollment_id,
                'grade_id' => $r->grade_id !== null ? (int) $r->grade_id : null,
                'score' => $r->score !== null ? (string) $r->score : null,
                'is_absent' => (bool) $r->is_absent,
                'grade_status' => $r->grade_status !== null ? (int) $r->grade_status : null,
                'entered_at' => $r->entered_at !== null ? (string) $r->entered_at : null,
                'entered_by' => $r->entered_by !== null ? (string) $r->entered_by : null,
            ])
            ->all();
    }

    public function history(int $schoolId, int $academicYearId, int $examEnrollmentId): array
    {
        $seat = DB::table(SchemaHelper::qualified('exams', 'exam_enrollments').' as ee')
            ->join(SchemaHelper::qualified('exams', 'exam_sessions').' as es', 'es.id', '=', 'ee.exam_session_id')
            ->join(SchemaHelper::qualified('exams', 'exams').' as ex', 'ex.id', '=', 'es.exam_id')
            ->join(SchemaHelper::qualified('curriculum', 'subjects').' as sub', 'sub.id', '=', 'es.subject_id')
            ->join(SchemaHelper::qualified('enrollment', 'enrollments').' as en', 'en.id', '=', 'ee.enrollment_id')
            ->join(SchemaHelper::qualified('students', 'students').' as st', 'st.id', '=', 'en.student_id')
            ->where('ee.school_id', $schoolId)
            ->where('ee.id', $examEnrollmentId)
            ->where('ex.academic_year_id', $academicYearId)
            ->first(['ee.id', 'st.full_name', 'sub.name as subject_name', 'ex.name as exam_name', 'es.max_grade']);

        if ($seat === null) {
            return ['seat' => null, 'versions' => [], 'reasons' => [], 'reviews' => []];
        }

        $versions = DB::table(SchemaHelper::qualified('exams', 'student_grades').' as g')
            ->leftJoin('users as u', 'u.id', '=', 'g.entered_by')
            ->where('g.school_id', $schoolId)
            ->where('g.academic_year_id', $academicYearId)
            ->where('g.exam_enrollment_id', $examEnrollmentId)
            ->orderBy('g.entered_at')
            ->orderBy('g.id')
            ->get([
                'g.id', 'g.score', 'g.is_absent', 'g.max_score', 'g.status', 'g.is_current', 'g.correction_of_grade_id',
                'u.name as entered_by', 'g.entered_at', 'g.finalized_at', 'g.updated_at',
            ])
            ->map(static fn (object $r): array => [
                'id' => (int) $r->id,
                'score' => $r->score !== null ? (string) $r->score : null,
                'is_absent' => (bool) $r->is_absent,
                'max_score' => (string) $r->max_score,
                'status' => (int) $r->status,
                'is_current' => (bool) $r->is_current,
                'correction_of_grade_id' => $r->correction_of_grade_id !== null ? (int) $r->correction_of_grade_id : null,
                'entered_by' => $r->entered_by !== null ? (string) $r->entered_by : null,
                'entered_at' => (string) $r->entered_at,
                'finalized_at' => $r->finalized_at !== null ? (string) $r->finalized_at : null,
                'updated_at' => (string) $r->updated_at,
            ])
            ->all();

        // The correction / void reasons live only in the events' payloads (the outbox), keyed by the grade they ended.
        $reasons = [];
        $events = DB::table(SchemaHelper::qualified('audit', 'outbox_messages'))
            ->whereIn('event_type', [StudentGradeCorrected::class, StudentGradeVoided::class])
            ->whereRaw("(payload->>'school_id')::bigint = ?", [$schoolId])
            ->whereRaw("(payload->>'exam_enrollment_id')::bigint = ?", [$examEnrollmentId])
            ->orderBy('id')
            ->get(['event_type', 'payload', 'occurred_at']);
        $actorIds = [];
        foreach ($events as $event) {
            $payload = json_decode((string) $event->payload, true);
            if (! is_array($payload)) {
                continue;
            }
            $actor = $payload['corrected_by'] ?? $payload['voided_by'] ?? null;
            if ($actor !== null) {
                $actorIds[] = (int) $actor;
            }
        }
        $actors = DB::table('users')->whereIn('id', array_values(array_unique($actorIds)))->pluck('name', 'id')->all();
        foreach ($events as $event) {
            $payload = json_decode((string) $event->payload, true);
            if (! is_array($payload)) {
                continue;
            }
            $corrected = $event->event_type === StudentGradeCorrected::class;
            $gradeId = (int) ($corrected ? ($payload['previous_grade_id'] ?? 0) : ($payload['grade_id'] ?? 0));
            $actor = $payload['corrected_by'] ?? $payload['voided_by'] ?? null;
            $reasons[$gradeId] = [
                'kind' => $corrected ? 'corrected' : 'voided',
                'reason' => (string) ($payload['reason'] ?? ''),
                'by' => $actor !== null ? ($actors[(int) $actor] ?? null) : null,
                'at' => (string) ($payload['occurred_at'] ?? $event->occurred_at),
            ];
        }

        $gradeIds = array_column($versions, 'id');
        $reviews = $gradeIds === [] ? [] : DB::table(SchemaHelper::qualified('exams', 'grade_reviews').' as r')
            ->leftJoin('users as rq', 'rq.id', '=', 'r.requested_by')
            ->leftJoin('users as dc', 'dc.id', '=', 'r.decided_by')
            ->where('r.school_id', $schoolId)
            ->where('r.academic_year_id', $academicYearId)
            ->whereIn('r.grade_id', $gradeIds)
            ->orderBy('r.id')
            ->get([
                'r.review_number', 'r.grade_id', 'r.status', 'r.reason', 'rq.name as requested_by', 'r.requested_at',
                'dc.name as decided_by', 'r.decided_at', 'r.decision_note',
            ])
            ->map(static fn (object $r): array => [
                'review_number' => (string) $r->review_number,
                'grade_id' => (int) $r->grade_id,
                'status' => (string) $r->status,
                'reason' => (string) $r->reason,
                'requested_by' => $r->requested_by !== null ? (string) $r->requested_by : null,
                'requested_at' => $r->requested_at !== null ? (string) $r->requested_at : null,
                'decided_by' => $r->decided_by !== null ? (string) $r->decided_by : null,
                'decided_at' => $r->decided_at !== null ? (string) $r->decided_at : null,
                'decision_note' => $r->decision_note !== null ? (string) $r->decision_note : null,
            ])
            ->all();

        return [
            'seat' => [
                'exam_enrollment_id' => (int) $seat->id,
                'student_name' => (string) $seat->full_name,
                'subject_name' => (string) $seat->subject_name,
                'exam_name' => (string) $seat->exam_name,
                'max_grade' => (int) $seat->max_grade,
            ],
            'versions' => $versions,
            'reasons' => $reasons,
            'reviews' => $reviews,
        ];
    }

    public function terms(int $academicYearId): array
    {
        return DB::table(SchemaHelper::qualified('academic', 'terms'))
            ->where('academic_year_id', $academicYearId)
            ->orderBy('term_order')
            ->orderBy('id')
            ->get(['id', 'name', 'start_date', 'end_date'])
            ->map(static fn (object $r): array => [
                'id' => (int) $r->id,
                'name' => (string) $r->name,
                'start_date' => substr((string) $r->start_date, 0, 10),
                'end_date' => substr((string) $r->end_date, 0, 10),
            ])
            ->all();
    }

    public function examTypes(int $schoolId): array
    {
        return DB::table(SchemaHelper::qualified('exams', 'exam_types'))
            ->where('school_id', $schoolId)
            ->orderBy('id')
            ->get(['id', 'name'])
            ->map(static fn (object $r): array => ['id' => (int) $r->id, 'name' => (string) $r->name])
            ->all();
    }

    public function examFor(int $schoolId, int $academicYearId, int $termId, int $examTypeId): ?int
    {
        $id = DB::table(SchemaHelper::qualified('exams', 'exams'))
            ->where('school_id', $schoolId)
            ->where('academic_year_id', $academicYearId)
            ->where('term_id', $termId)
            ->where('exam_type_id', $examTypeId)
            ->where('status', '<>', ExamStatus::Cancelled->value)
            ->orderBy('id')
            ->value('id');

        return $id !== null ? (int) $id : null;
    }

    public function slot(int $schoolId, int $examId, int $subjectId, int $enrollmentId): array
    {
        $session = DB::table(SchemaHelper::qualified('exams', 'exam_sessions'))
            ->where('school_id', $schoolId)
            ->where('exam_id', $examId)
            ->where('subject_id', $subjectId)
            ->where('status', '<>', ExamSessionStatus::Cancelled->value)
            ->orderBy('id')
            ->first(['id', 'status']);
        if ($session === null) {
            return ['session_id' => null, 'session_status' => null, 'seat_id' => null];
        }
        $seat = DB::table(SchemaHelper::qualified('exams', 'exam_enrollments'))
            ->where('school_id', $schoolId)
            ->where('exam_session_id', $session->id)
            ->where('enrollment_id', $enrollmentId)
            ->whereIn('status', $this->activeSeats())
            ->value('id');

        return [
            'session_id' => (int) $session->id,
            'session_status' => (int) $session->status,
            'seat_id' => $seat !== null ? (int) $seat : null,
        ];
    }

    /**
     * @return list<int>
     */
    private function activeSeats(): array
    {
        return array_values(array_map(
            static fn (ExamEnrollmentStatus $s): int => $s->value,
            array_filter(ExamEnrollmentStatus::cases(), static fn (ExamEnrollmentStatus $s): bool => $s->isActiveSeat()),
        ));
    }

    public function occupiedPlaces(int $schoolId, int $academicYearId): array
    {
        return DB::table(SchemaHelper::qualified('enrollment', 'enrollments'))
            ->where('school_id', $schoolId)
            ->where('academic_year_id', $academicYearId)
            ->where('status', EnrollmentStatus::ACTIVE)
            ->whereNotNull('branch_id')
            ->whereNotNull('section_id')
            ->distinct()
            ->orderBy('branch_id')
            ->orderBy('department_id')
            ->orderBy('section_id')
            ->get(['branch_id', 'department_id', 'section_id'])
            ->map(static fn (object $r): array => [
                'branch_id' => (int) $r->branch_id,
                'department_id' => $r->department_id === null ? null : (int) $r->department_id,
                'section_id' => (int) $r->section_id,
            ])
            ->all();
    }

    public function subjectOrder(int $schoolId, int $academicYearId, int $classId): array
    {
        $order = [];
        DB::table(SchemaHelper::qualified('curriculum', 'curriculum_subjects').' as cs')
            ->join(SchemaHelper::qualified('curriculum', 'curricula').' as c', 'c.id', '=', 'cs.curriculum_id')
            ->where('c.school_id', $schoolId)
            ->where('c.academic_year_id', $academicYearId)
            ->where('c.class_id', $classId)
            ->where('c.status', 1)
            ->where('cs.status', 1)
            ->orderBy('cs.subject_order')
            ->orderBy('cs.id')
            ->get(['cs.subject_id'])
            ->each(static function (object $r) use (&$order): void {
                $order[(int) $r->subject_id] ??= count($order);
            });

        return $order;
    }

    public function typeCounts(int $schoolId, int $academicYearId, int $termId): array
    {
        $counts = [];
        DB::table(SchemaHelper::qualified('exams', 'student_grades').' as g')
            ->join(SchemaHelper::qualified('exams', 'exam_enrollments').' as ee', 'ee.id', '=', 'g.exam_enrollment_id')
            ->join(SchemaHelper::qualified('exams', 'exam_sessions').' as es', 'es.id', '=', 'ee.exam_session_id')
            ->join(SchemaHelper::qualified('exams', 'exams').' as ex', 'ex.id', '=', 'es.exam_id')
            ->where('g.school_id', $schoolId)
            ->where('g.academic_year_id', $academicYearId)
            ->where('g.is_current', true)
            ->where('ex.term_id', $termId)
            ->where('ex.status', '<>', ExamStatus::Cancelled->value)
            ->groupBy('ex.exam_type_id')
            ->get(['ex.exam_type_id', DB::raw('count(*) as n')])
            ->each(static function (object $r) use (&$counts): void {
                $counts[(int) $r->exam_type_id] = (int) $r->n;
            });

        return $counts;
    }

    public function summary(int $schoolId, int $academicYearId, array $examIds): array
    {
        if ($examIds === []) {
            return [];
        }

        return DB::table(SchemaHelper::qualified('exams', 'student_grades').' as g')
            ->join(SchemaHelper::qualified('exams', 'exam_enrollments').' as ee', 'ee.id', '=', 'g.exam_enrollment_id')
            ->join(SchemaHelper::qualified('exams', 'exam_sessions').' as es', 'es.id', '=', 'ee.exam_session_id')
            ->join(SchemaHelper::qualified('exams', 'exams').' as ex', 'ex.id', '=', 'es.exam_id')
            ->join(SchemaHelper::qualified('enrollment', 'enrollments').' as en', 'en.id', '=', 'ee.enrollment_id')
            ->join(SchemaHelper::qualified('curriculum', 'subjects').' as sub', 'sub.id', '=', 'es.subject_id')
            ->where('g.school_id', $schoolId)
            ->where('g.academic_year_id', $academicYearId)
            ->where('g.is_current', true)
            ->whereIn('ex.id', $examIds)
            ->where('es.status', '<>', ExamSessionStatus::Cancelled->value)
            ->whereIn('ee.status', $this->activeSeats())
            ->where('en.status', EnrollmentStatus::ACTIVE)
            ->groupBy('ex.exam_type_id', 'en.branch_id', 'en.department_id', 'en.class_id', 'en.section_id', 'es.subject_id', 'sub.name')
            ->get([
                'ex.exam_type_id', 'en.branch_id', 'en.department_id', 'en.class_id', 'en.section_id', 'es.subject_id', 'sub.name as subject_name',
                DB::raw('count(*) filter (where not g.is_absent) as entered'),
                DB::raw('count(*) filter (where g.is_absent) as absent'),
                DB::raw('count(*) filter (where not g.is_absent and g.score >= es.pass_grade) as passed'),
                DB::raw('coalesce(sum(g.score * 100.0 / nullif(es.max_grade, 0)) filter (where not g.is_absent), 0) as percent_sum'),
            ])
            ->map(static fn (object $r): array => [
                'exam_type_id' => (int) $r->exam_type_id,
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
            ->all();
    }

    public function placeStudents(int $schoolId, int $academicYearId): array
    {
        return DB::table(SchemaHelper::qualified('enrollment', 'enrollments'))
            ->where('school_id', $schoolId)
            ->where('academic_year_id', $academicYearId)
            ->where('status', EnrollmentStatus::ACTIVE)
            ->whereNotNull('section_id')
            ->groupBy('branch_id', 'department_id', 'class_id', 'section_id')
            ->orderBy('class_id')
            ->orderBy('section_id')
            ->get(['branch_id', 'department_id', 'class_id', 'section_id', DB::raw('count(*) as students')])
            ->map(static fn (object $r): array => [
                'branch_id' => $r->branch_id !== null ? (int) $r->branch_id : null,
                'department_id' => $r->department_id !== null ? (int) $r->department_id : null,
                'class_id' => (int) $r->class_id,
                'section_id' => (int) $r->section_id,
                'students' => (int) $r->students,
            ])
            ->all();
    }
}
