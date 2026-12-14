<?php

namespace App\Infrastructure\Persistence\Grading;

use App\Application\Grading\Contracts\DecisionStorePort;
use App\Application\Grading\Contracts\GradebookStorePort;
use App\Application\Grading\Contracts\ResultStorePort;
use App\Database\SchemaHelper;
use App\Database\StudentGradesPartitionManager;
use App\Domain\Exams\ValueObjects\GradeStatus;
use App\Domain\Grading\Data\CalcAdjustment;
use App\Domain\Grading\Data\CalcExemption;
use App\Domain\Grading\Data\Mark;
use App\Domain\Grading\Data\SheetRecord;
use App\Domain\Grading\Data\StoredMark;
use App\Domain\Grading\Data\StudentPlace;
use App\Domain\Grading\ValueObjects\AdjustmentType;
use App\Domain\Grading\ValueObjects\DecisionStatus;
use App\Domain\Grading\ValueObjects\ExemptionMethod;
use App\Domain\Grading\ValueObjects\GradebookSheetStatus;
use App\Domain\Grading\ValueObjects\MarkState;
use App\Domain\Grading\ValueObjects\SheetAction;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * «نظام الدرجات» writes (ADR-026). Marks go to the official source only — exams.student_grades, assessment path —
 * as INSERT / VOID / FINALIZE (the in-place-update trigger allows nothing else). RLS applies (app.current_school_id).
 */
final class PostgresGradingStore implements DecisionStorePort, GradebookStorePort, ResultStorePort
{
    private const SHEET_COLUMNS = ['id', 'school_id', 'academic_year_id', 'plan_id', 'item_id', 'subject_id', 'section_id', 'status', 'lock_version', 'submitted_by', 'approved_by'];

    /** Enrollment statuses that sit in a section's gradebook: active (1). */
    private const ACTIVE_ENROLLMENT = 1;

    // ── Gradebook ────────────────────────────────────────────────────────────────────────────────────────────────

    public function section(int $schoolId, int $sectionId): ?array
    {
        $row = DB::table(SchemaHelper::qualified('enrollment', 'sections').' as s')
            ->join(SchemaHelper::qualified('enrollment', 'classes').' as c', 'c.id', '=', 's.class_id')
            ->where('s.id', $sectionId)->where('c.school_id', $schoolId)
            ->first(['c.id as class_id', 'c.academic_year_id']);

        return $row === null ? null : ['class_id' => (int) $row->class_id, 'academic_year_id' => (int) $row->academic_year_id];
    }

    public function sectionRoster(int $schoolId, int $academicYearId, int $sectionId): array
    {
        $int = static fn (mixed $v): ?int => $v === null ? null : (int) $v;

        return DB::table(SchemaHelper::qualified('enrollment', 'enrollments').' as e')
            ->join(SchemaHelper::qualified('students', 'students').' as st', 'st.id', '=', 'e.student_id')
            ->where('e.school_id', $schoolId)
            ->where('e.academic_year_id', $academicYearId)
            ->where('e.section_id', $sectionId)
            ->where('e.status', self::ACTIVE_ENROLLMENT)
            ->whereNull('e.effective_to')
            ->orderBy('st.full_name')->orderBy('e.id')
            ->get(['e.id', 'e.student_id', 'st.full_name', 'st.student_code', 'e.branch_id', 'e.department_id', 'e.class_id', 'e.section_id'])
            ->map(static fn (object $r): StudentPlace => new StudentPlace(
                (int) $r->id, (int) $r->student_id, (string) $r->full_name, $int($r->branch_id), $int($r->department_id),
                (int) $r->class_id, (int) $r->section_id, $r->student_code === null ? null : (string) $r->student_code,
            ))
            ->all();
    }

    public function subjectPassGrade(int $subjectId): string
    {
        $value = DB::table(SchemaHelper::qualified('curriculum', 'subjects'))->where('id', $subjectId)->value('pass_grade');

        return bcadd((string) ($value ?? 50), '0', 2);
    }

    public function yearSections(int $schoolId, int $academicYearId): array
    {
        return $this->sheets()->where('school_id', $schoolId)->where('academic_year_id', $academicYearId)
            ->distinct()->orderBy('section_id')->pluck('section_id')->map(static fn (mixed $v): int => (int) $v)->all();
    }

    public function sectionSubjects(int $schoolId, int $academicYearId, int $sectionId): array
    {
        return $this->sheets()->where('school_id', $schoolId)->where('academic_year_id', $academicYearId)->where('section_id', $sectionId)
            ->distinct()->orderBy('subject_id')->pluck('subject_id')->map(static fn (mixed $v): int => (int) $v)->all();
    }

    public function subjectTypes(array $subjectIds): array
    {
        if ($subjectIds === []) {
            return [];
        }
        $out = [];
        // The normalized types, plus the subject's primary type (a subject without rows in subject_types keeps it).
        DB::table(SchemaHelper::qualified('curriculum', 'subjects'))->whereIn('id', $subjectIds)->get(['id', 'subject_type'])
            ->each(static function (object $r) use (&$out): void {
                $out[(int) $r->id][] = (int) $r->subject_type;
            });
        DB::table(SchemaHelper::qualified('curriculum', 'subject_types'))->whereIn('subject_id', $subjectIds)->get(['subject_id', 'subject_type'])
            ->each(static function (object $r) use (&$out): void {
                $out[(int) $r->subject_id][] = (int) $r->subject_type;
            });

        return array_map(static fn (array $types): array => array_values(array_unique($types)), $out);
    }

    public function subjectExists(int $subjectId): bool
    {
        return DB::table(SchemaHelper::qualified('curriculum', 'subjects'))->where('id', $subjectId)->exists();
    }

    public function lockSheet(int $schoolId, int $academicYearId, int $itemId, int $subjectId, int $sectionId): ?SheetRecord
    {
        $row = $this->sheets()->where('school_id', $schoolId)->where('academic_year_id', $academicYearId)
            ->where('item_id', $itemId)->where('subject_id', $subjectId)->where('section_id', $sectionId)
            ->lockForUpdate()->first(self::SHEET_COLUMNS);

        return $row === null ? null : self::sheet($row);
    }

    public function lockSheetById(int $sheetId, int $schoolId): ?SheetRecord
    {
        $row = $this->sheets()->where('id', $sheetId)->where('school_id', $schoolId)->lockForUpdate()->first(self::SHEET_COLUMNS);

        return $row === null ? null : self::sheet($row);
    }

    public function createSheet(int $schoolId, int $academicYearId, int $planId, int $itemId, int $subjectId, int $sectionId, int $actorUserId): SheetRecord
    {
        $id = (int) $this->sheets()->insertGetId([
            'school_id' => $schoolId,
            'academic_year_id' => $academicYearId,
            'plan_id' => $planId,
            'item_id' => $itemId,
            'subject_id' => $subjectId,
            'section_id' => $sectionId,
            'created_by' => $actorUserId,
        ]);

        return self::sheet($this->sheets()->where('id', $id)->lockForUpdate()->first(self::SHEET_COLUMNS));
    }

    public function updateSheet(int $sheetId, GradebookSheetStatus $status, ?string $stamp, int $actorUserId, ?string $note, bool $selfApproved = false): void
    {
        $set = ['status' => $status->value, 'lock_version' => DB::raw('lock_version + 1'), 'updated_at' => DB::raw('NOW()'), 'last_note' => $note];
        if ($stamp !== null) {
            $set[$stamp.'_by'] = $actorUserId;
            $set[$stamp.'_at'] = DB::raw('NOW()');
        }
        if ($stamp === 'approved') {
            $set['self_approved'] = $selfApproved;
        }
        if ($status === GradebookSheetStatus::Draft) {
            // Back to the teacher: the next submission is a new one (and approval needs four eyes again).
            $set += ['submitted_by' => null, 'submitted_at' => null, 'reviewed_by' => null, 'reviewed_at' => null,
                'approved_by' => null, 'approved_at' => null, 'locked_by' => null, 'locked_at' => null, 'self_approved' => false];
        }
        $this->sheets()->where('id', $sheetId)->update($set);
    }

    public function touchSheet(int $sheetId): void
    {
        $this->sheets()->where('id', $sheetId)->update(['lock_version' => DB::raw('lock_version + 1'), 'updated_at' => DB::raw('NOW()')]);
    }

    public function addEvent(int $sheetId, int $schoolId, SheetAction $action, ?GradebookSheetStatus $from, GradebookSheetStatus $to, ?string $note, int $affected, int $actorUserId): void
    {
        DB::table(SchemaHelper::qualified('grading', 'gradebook_sheet_events'))->insert([
            'sheet_id' => $sheetId,
            'school_id' => $schoolId,
            'action' => $action->value,
            'from_status' => $from?->value,
            'to_status' => $to->value,
            'note' => $note,
            'affected' => $affected,
            'actor_id' => $actorUserId,
        ]);
    }

    public function currentMarks(int $schoolId, int $academicYearId, int $subjectId, array $enrollmentIds, array $itemIds): array
    {
        if ($enrollmentIds === [] || $itemIds === []) {
            return [];
        }
        $out = [];
        $this->grades()
            ->where('school_id', $schoolId)->where('academic_year_id', $academicYearId)->where('subject_id', $subjectId)
            ->whereIn('enrollment_id', $enrollmentIds)->whereIn('assessment_item_id', $itemIds)
            ->where('is_current', true)
            ->get(['id', 'enrollment_id', 'assessment_item_id', 'score', 'is_absent', 'is_excused', 'status', 'entered_by', 'entered_at'])
            ->each(static function (object $r) use (&$out): void {
                $state = (bool) $r->is_absent ? ((bool) $r->is_excused ? MarkState::Excused : MarkState::Absent) : MarkState::Scored;
                $out[(int) $r->enrollment_id][(int) $r->assessment_item_id] = new StoredMark(
                    id: (int) $r->id,
                    enrollmentId: (int) $r->enrollment_id,
                    itemId: (int) $r->assessment_item_id,
                    mark: new Mark($state, $r->score === null ? null : bcadd((string) $r->score, '0', 2), (int) $r->id),
                    finalized: (int) $r->status === GradeStatus::Finalized->value,
                    enteredBy: $r->entered_by === null ? null : (int) $r->entered_by,
                    enteredAt: $r->entered_at === null ? null : (string) $r->entered_at,
                );
            });

        return $out;
    }

    public function insertMark(
        StudentPlace $student,
        int $schoolId,
        int $academicYearId,
        int $subjectId,
        int $planId,
        int $itemId,
        Mark $mark,
        string $maxScore,
        bool $finalized,
        ?int $correctionOf,
        ?string $note,
        int $actorUserId,
    ): int {
        if (! StudentGradesPartitionManager::partitionExists($academicYearId)) {
            StudentGradesPartitionManager::ensurePartitionForAcademicYear($academicYearId);
        }
        $absent = $mark->state === MarkState::Absent || $mark->state === MarkState::Excused;

        return (int) $this->grades()->insertGetId([
            'academic_year_id' => $academicYearId,
            'school_id' => $schoolId,
            'exam_enrollment_id' => null,
            'exam_session_id' => null,
            'assessment_plan_id' => $planId,
            'assessment_item_id' => $itemId,
            'enrollment_id' => $student->enrollmentId,
            'student_id' => $student->studentId,
            'subject_id' => $subjectId,
            'score' => $absent ? null : $mark->score,
            'max_score' => $maxScore,
            'is_absent' => $absent,
            'is_excused' => $mark->state === MarkState::Excused,
            'status' => $finalized ? GradeStatus::Finalized->value : GradeStatus::Entered->value,
            'is_current' => true,
            'correction_of_grade_id' => $correctionOf,
            'entry_note' => $note,
            'entered_by' => $actorUserId,
            'entered_at' => DB::raw('NOW()'),
            'finalized_at' => $finalized ? DB::raw('NOW()') : null,
        ], 'id');
    }

    public function voidMark(int $gradeId, int $academicYearId): void
    {
        $this->grades()->where('id', $gradeId)->where('academic_year_id', $academicYearId)->where('is_current', true)
            ->update(['status' => GradeStatus::Voided->value, 'is_current' => false, 'updated_at' => DB::raw('NOW()')]);
    }

    public function finalizeMarks(int $schoolId, int $academicYearId, int $subjectId, array $enrollmentIds, array $itemIds): int
    {
        if ($enrollmentIds === [] || $itemIds === []) {
            return 0;
        }

        return $this->grades()
            ->where('school_id', $schoolId)->where('academic_year_id', $academicYearId)->where('subject_id', $subjectId)
            ->whereIn('enrollment_id', $enrollmentIds)->whereIn('assessment_item_id', $itemIds)
            ->where('is_current', true)
            ->whereIn('status', [GradeStatus::Draft->value, GradeStatus::Entered->value, GradeStatus::Submitted->value])
            ->update(['status' => GradeStatus::Finalized->value, 'finalized_at' => DB::raw('NOW()'), 'updated_at' => DB::raw('NOW()')]);
    }

    // ── Decisions ────────────────────────────────────────────────────────────────────────────────────────────────

    public function enrollment(int $schoolId, int $enrollmentId): ?array
    {
        $row = DB::table(SchemaHelper::qualified('enrollment', 'enrollments'))
            ->where('id', $enrollmentId)->where('school_id', $schoolId)
            ->first(['id', 'student_id', 'academic_year_id', 'section_id', 'class_id']);

        return $row === null ? null : [
            'enrollment_id' => (int) $row->id,
            'student_id' => (int) $row->student_id,
            'academic_year_id' => (int) $row->academic_year_id,
            'section_id' => (int) $row->section_id,
            'class_id' => (int) $row->class_id,
        ];
    }

    public function insertAdjustment(array $row): int
    {
        return (int) DB::table(SchemaHelper::qualified('grading', 'adjustments'))->insertGetId($row);
    }

    public function insertExemption(array $row): int
    {
        return (int) DB::table(SchemaHelper::qualified('grading', 'exemptions'))->insertGetId($row);
    }

    public function lockDecision(string $table, int $id, int $schoolId): ?array
    {
        $row = DB::table(SchemaHelper::qualified('grading', self::decisionTable($table)))
            ->where('id', $id)->where('school_id', $schoolId)->lockForUpdate()->first(['id', 'status', 'requested_by']);

        return $row === null ? null : ['id' => (int) $row->id, 'status' => (int) $row->status, 'requested_by' => $row->requested_by === null ? null : (int) $row->requested_by];
    }

    public function decide(string $table, int $id, DecisionStatus $status, int $actorUserId, ?string $note): void
    {
        DB::table(SchemaHelper::qualified('grading', self::decisionTable($table)))->where('id', $id)->update([
            'status' => $status->value,
            'decided_by' => $actorUserId,
            'decided_at' => DB::raw('NOW()'),
            'decision_note' => $note,
            'updated_at' => DB::raw('NOW()'),
        ]);
    }

    public function approvedAdjustments(int $schoolId, int $academicYearId, int $subjectId, array $enrollmentIds, bool $includeAuto = true): array
    {
        if ($enrollmentIds === []) {
            return [];
        }
        $out = [];
        DB::table(SchemaHelper::qualified('grading', 'adjustments'))
            ->where('school_id', $schoolId)->where('academic_year_id', $academicYearId)->where('subject_id', $subjectId)
            ->whereIn('enrollment_id', $enrollmentIds)->where('status', DecisionStatus::Approved->value)
            ->when(! $includeAuto, static fn ($q) => $q->where(static fn ($w) => $w->whereNull('reference')->orWhere('reference', '<>', DecisionStorePort::AUTO_REFERENCE)))
            ->orderBy('id')
            ->get(['id', 'enrollment_id', 'adjustment_type', 'amount'])
            ->each(static function (object $r) use (&$out): void {
                $out[(int) $r->enrollment_id][] = new CalcAdjustment((int) $r->id, AdjustmentType::from((int) $r->adjustment_type), bcadd((string) $r->amount, '0', 2));
            });

        return $out;
    }

    public function cancelAutoDecisions(int $schoolId, int $academicYearId, array $enrollmentIds, int $actorUserId): int
    {
        if ($enrollmentIds === []) {
            return 0;
        }

        return DB::table(SchemaHelper::qualified('grading', 'adjustments'))
            ->where('school_id', $schoolId)->where('academic_year_id', $academicYearId)
            ->whereIn('enrollment_id', $enrollmentIds)->where('reference', DecisionStorePort::AUTO_REFERENCE)
            ->where('status', DecisionStatus::Approved->value)
            ->update(['status' => DecisionStatus::Cancelled->value, 'decided_by' => $actorUserId, 'decided_at' => DB::raw('NOW()'),
                'decision_note' => 'أُعيد حساب القرار', 'updated_at' => DB::raw('NOW()')]);
    }

    public function approvedExemptions(int $schoolId, int $academicYearId, int $subjectId, array $students): array
    {
        if ($students === []) {
            return [];
        }
        $rows = DB::table(SchemaHelper::qualified('grading', 'exemptions'))
            ->where('school_id', $schoolId)->where('academic_year_id', $academicYearId)->where('subject_id', $subjectId)
            ->where('status', DecisionStatus::Approved->value)
            ->orderBy('decided_at')->orderBy('id')
            ->get(['id', 'enrollment_id', 'department_id', 'class_id', 'section_id', 'method', 'score']);
        $out = [];
        foreach ($students as $s) {
            $best = null;
            $bestRank = -1;
            foreach ($rows as $r) {
                $rank = self::exemptionRank($r, $s);
                if ($rank >= $bestRank && $rank >= 0) {
                    $best = $r;
                    $bestRank = $rank;
                }
            }
            if ($best !== null) {
                $out[$s->enrollmentId] = new CalcExemption((int) $best->id, ExemptionMethod::from((int) $best->method),
                    $best->score === null ? null : bcadd((string) $best->score, '0', 2));
            }
        }

        return $out;
    }

    /** -1 = does not apply; individual 10; else 3 section, 2 class, 1 specialization, 0 whole school (the latest wins a tie). */
    private static function exemptionRank(object $r, StudentPlace $s): int
    {
        if ($r->enrollment_id !== null) {
            return (int) $r->enrollment_id === $s->enrollmentId ? 10 : -1;
        }
        if (($r->section_id !== null && (int) $r->section_id !== $s->sectionId)
            || ($r->class_id !== null && (int) $r->class_id !== $s->classId)
            || ($r->department_id !== null && (int) $r->department_id !== $s->departmentId)) {
            return -1;
        }

        return $r->section_id !== null ? 3 : ($r->class_id !== null ? 2 : ($r->department_id !== null ? 1 : 0));
    }

    // ── Results ──────────────────────────────────────────────────────────────────────────────────────────────────

    public function insertRun(int $schoolId, int $academicYearId, int $planId, int $subjectId, int $sectionId, array $counts, int $actorUserId): int
    {
        return (int) DB::table(SchemaHelper::qualified('grading', 'calculation_runs'))->insertGetId([
            'school_id' => $schoolId,
            'academic_year_id' => $academicYearId,
            'plan_id' => $planId,
            'subject_id' => $subjectId,
            'section_id' => $sectionId,
            'students' => $counts['students'] ?? 0,
            'complete' => $counts['complete'] ?? 0,
            'incomplete' => $counts['incomplete'] ?? 0,
            'passed' => $counts['passed'] ?? 0,
            'failed' => $counts['failed'] ?? 0,
            'initiated_by' => $actorUserId,
        ]);
    }

    public function currentFingerprints(int $schoolId, int $academicYearId, int $subjectId, array $enrollmentIds): array
    {
        if ($enrollmentIds === []) {
            return [];
        }

        return DB::table(SchemaHelper::qualified('grading', 'subject_results'))
            ->where('school_id', $schoolId)->where('academic_year_id', $academicYearId)->where('subject_id', $subjectId)
            ->whereIn('enrollment_id', $enrollmentIds)->where('is_current', true)
            ->pluck('input_fingerprint', 'enrollment_id')
            ->mapWithKeys(static fn (mixed $f, mixed $id): array => [(int) $id => trim((string) $f)])
            ->all();
    }

    public function supersede(int $schoolId, int $academicYearId, int $subjectId, array $enrollmentIds): void
    {
        if ($enrollmentIds === []) {
            return;
        }
        DB::table(SchemaHelper::qualified('grading', 'subject_results'))
            ->where('school_id', $schoolId)->where('academic_year_id', $academicYearId)->where('subject_id', $subjectId)
            ->whereIn('enrollment_id', $enrollmentIds)->where('is_current', true)
            ->update(['is_current' => false]);
    }

    public function insertResult(array $row): void
    {
        DB::table(SchemaHelper::qualified('grading', 'subject_results'))->insert($row);
    }

    // ── helpers ──────────────────────────────────────────────────────────────────────────────────────────────────

    private function sheets(): Builder
    {
        return DB::table(SchemaHelper::qualified('grading', 'gradebook_sheets'));
    }

    private function grades(): Builder
    {
        return DB::table(SchemaHelper::qualified('exams', 'student_grades'));
    }

    private static function decisionTable(string $table): string
    {
        return $table === 'exemptions' ? 'exemptions' : 'adjustments';
    }

    private static function sheet(object $r): SheetRecord
    {
        return new SheetRecord(
            id: (int) $r->id,
            schoolId: (int) $r->school_id,
            academicYearId: (int) $r->academic_year_id,
            planId: (int) $r->plan_id,
            itemId: (int) $r->item_id,
            subjectId: (int) $r->subject_id,
            sectionId: (int) $r->section_id,
            status: GradebookSheetStatus::from((int) $r->status),
            lockVersion: (int) $r->lock_version,
            submittedBy: $r->submitted_by === null ? null : (int) $r->submitted_by,
            approvedBy: $r->approved_by === null ? null : (int) $r->approved_by,
        );
    }
}
