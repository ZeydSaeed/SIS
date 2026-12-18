<?php

namespace App\Application\Grading\Support;

use App\Application\Grading\Contracts\CommitteeChairPort;
use App\Application\Grading\Contracts\EntryDeadlinePort;
use App\Application\Grading\Contracts\GradebookStorePort;
use App\Application\Grading\Contracts\GradingAuthorityPort;
use App\Application\Grading\Contracts\ResultsEntryGatePort;
use App\Application\Grading\Contracts\TeachingAssignmentsPort;
use App\Domain\Committee\Services\CommitteeRules;
use App\Domain\Exams\Data\PlanItemSnapshot;
use App\Domain\Exams\ValueObjects\AssessmentPlanStatus;
use App\Domain\Exams\ValueObjects\PlanItemKind;
use App\Domain\Grading\Data\Mark;
use App\Domain\Grading\Data\SheetRecord;
use App\Domain\Grading\Data\StudentPlace;
use App\Domain\Grading\Data\TeacherAssignment;
use App\Domain\Grading\Exceptions\GradingException;
use App\Domain\Grading\Services\GradebookWorkflow;
use App\Domain\Grading\Services\GradingCoverage;
use App\Domain\Grading\Services\MarkParser;
use App\Domain\Grading\ValueObjects\GradebookSheetStatus;
use App\Domain\Grading\ValueObjects\GradingAbility;
use App\Domain\Grading\ValueObjects\MarkState;
use App\Domain\Grading\ValueObjects\SheetAction;
use App\Domain\Results\Services\ResultsEntryPolicy;
use DateTimeImmutable;

/**
 * The gradebook (ADR-026): one sheet = one entry period of one subject in one section, for the students the period's
 * plan applies to. Marks are written to the official source only (exams.student_grades): every change is VOID +
 * INSERT, approval finalizes in place, a correction after approval needs grades.correct and a reason.
 */
final class GradebookService
{
    public function __construct(
        private readonly GradebookStorePort $store,
        private readonly GradingPlans $plans,
        private readonly GradingAuthorityPort $authority,
        private readonly TeachingAssignmentsPort $assignments,
        private readonly ResultsEntryGatePort $entryGate,
        private readonly EntryDeadlinePort $deadlines,
        private readonly CommitteeChairPort $committeeChair,
    ) {}

    /**
     * The «النتائج» entry rules (DEC-077, phase 2) when they bind the actor: a teacher entering their own assignments;
     * null for whoever may enter any mark (staff are not limited by the teachers' window).
     */
    private function teacherPolicy(GradebookContext $ctx): ?ResultsEntryPolicy
    {
        if ($ctx->enterAny) {
            return null;
        }
        $policy = $this->entryGate->policy($ctx->schoolId, $ctx->academicYearId);
        // «صلاحيات المدرسين» (DEC-087): the teacher's own setting, and the section's — the assignment that covers this
        // sheet (a section-wide one before a class-wide one).
        $covering = array_values(array_filter($ctx->assignments,
            fn (TeacherAssignment $a): bool => $a->teacherId !== null && GradingCoverage::coversSection([$a], $ctx->subjectId, $ctx->sectionId, $ctx->classId)));
        if ($covering === []) {
            return $policy;
        }
        usort($covering, static fn (TeacherAssignment $x, TeacherAssignment $y): int => ($y->sectionId !== null) <=> ($x->sectionId !== null));
        $own = $this->entryGate->teacherSettings($ctx->schoolId, $ctx->academicYearId)[$covering[0]->teacherId] ?? null;
        $section = is_array($own) && $covering[0]->id !== null ? ($own['sections'][$covering[0]->id] ?? null) : null;

        return $policy->forTeacher(is_array($own) ? $own : null, is_array($section) ? $section : null);
    }

    /**
     * The teacher's assignments without the ones «بلا دخول» for them (DEC-087: a blocked section is hidden from its
     * teacher, as if not theirs) — the teacher's own mode, else the section's, else the school's.
     *
     * @param  list<TeacherAssignment>  $assignments
     * @return list<TeacherAssignment>
     */
    public function openAssignments(int $schoolId, int $academicYearId, array $assignments): array
    {
        if ($assignments === []) {
            return [];
        }
        $policy = $this->entryGate->policy($schoolId, $academicYearId);
        $settings = $this->entryGate->teacherSettings($schoolId, $academicYearId);

        return array_values(array_filter($assignments, static function (TeacherAssignment $a) use ($policy, $settings): bool {
            $own = $a->teacherId === null ? null : ($settings[$a->teacherId] ?? null);
            $section = is_array($own) && $a->id !== null ? ($own['sections'][$a->id] ?? null) : null;

            return ! $policy->forTeacher(is_array($own) ? $own : null, is_array($section) ? $section : null)->blocksAccess();
        }));
    }

    /**
     * Whether this sheet is open for the acting teacher right now (DEC-087) — the very rules save and submit apply,
     * read beforehand so a page can show a closed sheet as closed: `blocked` (no access), `closed` (view only, or past
     * the date), `window` (no place of the sheet open). Staff (enter any) are not bound.
     *
     * @return array{open: bool, reason: ?string}
     */
    public function entryState(GradebookContext $ctx): array
    {
        $policy = $this->teacherPolicy($ctx);
        if ($policy === null) {
            return ['open' => true, 'reason' => null];
        }
        if ($policy->blocksAccess()) {
            return ['open' => false, 'reason' => 'blocked'];
        }
        if (! $policy->mayEnter(new DateTimeImmutable('now'))) {
            return ['open' => false, 'reason' => 'closed'];
        }
        foreach ($ctx->students as $student) {
            if ($this->placeOpen($policy, $ctx, $student)) {
                return ['open' => true, 'reason' => null];
            }
        }

        return ['open' => $ctx->students === [], 'reason' => $ctx->students === [] ? null : 'window'];
    }

    /** The student's place is open in «إدخال الدرجات» (unknown section = closed). */
    private function placeOpen(ResultsEntryPolicy $policy, GradebookContext $ctx, StudentPlace $student): bool
    {
        $key = $this->entryGate->placeKey($ctx->schoolId, $student->sectionId, $student->branchId, $student->departmentId, $student->classId);

        return $key !== null && $policy->placeOpen($key);
    }

    /**
     * Everything a sheet needs, checked: the section is of the year, the item is an entry period of an active plan that
     * applies to at least one student of the section for this subject.
     */
    public function context(int $schoolId, int $academicYearId, int $sectionId, int $subjectId, int $itemId, int $actorUserId): GradebookContext
    {
        $section = $this->store->section($schoolId, $sectionId);
        if ($section === null || $section['academic_year_id'] !== $academicYearId || ! $this->store->subjectExists($subjectId)) {
            throw GradingException::notFound();
        }
        $roster = $this->store->sectionRoster($schoolId, $academicYearId, $sectionId);
        $planOf = $this->plans->resolve($schoolId, $academicYearId, $subjectId, $roster);

        $planId = null;
        foreach (array_unique(array_filter($planOf)) as $candidate) {
            foreach ($this->plans->items($candidate) as $item) {
                if ($item->id === $itemId) {
                    $planId = $candidate;
                }
            }
        }
        if ($planId === null) {
            throw GradingException::noPlan();
        }
        $plan = $this->plans->plan($planId, $schoolId);
        if ($plan === null || $plan->status !== AssessmentPlanStatus::Active) {
            throw GradingException::noPlan();
        }
        $items = $this->plans->items($planId);
        $period = GradingPlans::byId($items)[$itemId];
        if ($period->kind !== PlanItemKind::Exam) {
            throw GradingException::invalidInput();
        }

        $students = array_values(array_filter($roster, static fn (StudentPlace $s): bool => ($planOf[$s->enrollmentId] ?? null) === $planId));

        return new GradebookContext(
            schoolId: $schoolId,
            academicYearId: $academicYearId,
            sectionId: $sectionId,
            classId: $section['class_id'],
            subjectId: $subjectId,
            plan: $plan,
            items: $items,
            period: $period,
            leaves: GradingPlans::leaves($items, $itemId),
            students: $students,
            enterAny: $this->authority->allows($actorUserId, $schoolId, GradingAbility::EnterAny),
            enterOwn: $this->authority->allows($actorUserId, $schoolId, GradingAbility::EnterOwn),
            assignments: $this->assignments->of($actorUserId, $schoolId, $academicYearId),
        );
    }

    /**
     * Saves typed / pasted marks of a draft sheet. Rows that fail (bad value, above maximum, not assigned, not on the
     * sheet) are reported one by one; the others are saved.
     *
     * @param  list<array{enrollment_id: int, item_id: int, value: ?string}>  $rows
     * @return array<string, mixed>
     */
    public function save(GradebookContext $ctx, array $rows, ?int $lockVersion, int $actorUserId): array
    {
        if (! $ctx->enterAny && ! $ctx->enterOwn) {
            throw GradingException::forbidden();
        }
        $sheet = $this->sheet($ctx, $actorUserId);
        if (! $sheet->status->isEditable()) {
            throw GradingException::sheetNotEditable();
        }
        if ($lockVersion !== null && $lockVersion !== $sheet->lockVersion) {
            throw GradingException::staleSheet();
        }
        $now = new DateTimeImmutable('now');
        $policy = $this->teacherPolicy($ctx);
        if ($policy !== null && ! $policy->mayEnter($now)) {
            throw GradingException::entryClosed();
        }
        // «اللجنة الامتحانية» (PD-016): after the committee's deadline a teacher's marks are refused, unless the
        // committee extended that teacher; whoever may enter any mark (staff) is not bound, as with the entry window.
        if (! $ctx->enterAny) {
            $block = CommitteeRules::entryBlock(
                $this->deadlines->covering($ctx->schoolId, $ctx->academicYearId, $ctx->sectionId, $ctx->classId, $ctx->subjectId, $ctx->period->id, $actorUserId),
                $now,
            );
            if ($block !== null) {
                throw $block === 'grading.entry_not_open' ? GradingException::entryNotOpen() : GradingException::deadlinePassed();
            }
        }

        $students = $ctx->studentsById();
        $leaves = $ctx->leavesById();
        $current = $this->store->currentMarks($ctx->schoolId, $ctx->academicYearId, $ctx->subjectId, array_keys($students), array_keys($leaves));
        $firstEntered = $policy === null ? [] : $this->entryGate->firstEntered($ctx->schoolId, $ctx->academicYearId, $ctx->subjectId, array_keys($students), array_keys($leaves));
        $saved = 0;
        $cleared = 0;
        $unchanged = 0;
        $errors = [];

        foreach ($rows as $row) {
            $enrollmentId = (int) $row['enrollment_id'];
            $itemId = (int) $row['item_id'];
            $student = $students[$enrollmentId] ?? null;
            $leaf = $leaves[$itemId] ?? null;
            if ($student === null || $leaf === null) {
                $errors[] = ['enrollment_id' => $enrollmentId, 'item_id' => $itemId, 'code' => 'grading.not_on_sheet'];

                continue;
            }
            if (! $ctx->canEnter($student, $leaf)) {
                $errors[] = ['enrollment_id' => $enrollmentId, 'item_id' => $itemId, 'code' => 'grading.not_assigned'];

                continue;
            }
            if ($policy !== null && ! $this->placeOpen($policy, $ctx, $student)) {
                $errors[] = ['enrollment_id' => $enrollmentId, 'item_id' => $itemId, 'code' => 'grading.entry_closed'];

                continue;
            }
            try {
                $mark = MarkParser::parse($row['value'] ?? null, (string) $leaf->maxScore);
            } catch (GradingException $e) {
                $errors[] = ['enrollment_id' => $enrollmentId, 'item_id' => $itemId, 'code' => $e->errorCode()];

                continue;
            }

            $old = $current[$enrollmentId][$itemId] ?? null;
            if ($old !== null && $old->mark->sameAs($mark)) {
                $unchanged++;

                continue;
            }
            if ($old === null && $mark->state === MarkState::Missing) {
                $unchanged++;

                continue;
            }
            // «مدة السماح بتعديل الدرجة»: a teacher changes (or clears) a mark only within the limit of its first entry.
            if ($old !== null && $policy !== null && ! $policy->mayChange($firstEntered[$enrollmentId][$itemId] ?? null, $now)) {
                $errors[] = ['enrollment_id' => $enrollmentId, 'item_id' => $itemId, 'code' => 'grading.edit_time_over'];

                continue;
            }
            if ($old !== null) {
                $this->store->voidMark($old->id, $ctx->academicYearId);
            }
            if ($mark->state === MarkState::Missing) {
                $cleared++;

                continue;
            }
            $this->store->insertMark($student, $ctx->schoolId, $ctx->academicYearId, $ctx->subjectId, $ctx->plan->id, $leaf->id,
                $mark, (string) $leaf->maxScore, false, $old?->id, null, $actorUserId);
            $saved++;
        }

        if ($saved + $cleared > 0) {
            $this->store->touchSheet($sheet->id);
            $this->store->addEvent($sheet->id, $ctx->schoolId, SheetAction::Saved, $sheet->status, $sheet->status, null, $saved + $cleared, $actorUserId);
        }

        return [
            'sheet_id' => $sheet->id,
            'saved' => $saved,
            'cleared' => $cleared,
            'unchanged' => $unchanged,
            'errors' => $errors,
            'lock_version' => $sheet->lockVersion + ($saved + $cleared > 0 ? 1 : 0),
        ];
    }

    /**
     * One workflow step of a sheet: submit (entry), take / approve / return / lock (approval), reopen (correction).
     *
     * @return array<string, mixed>
     */
    public function transition(GradebookContext $ctx, SheetRecord $sheet, SheetAction $action, ?string $note, ?int $lockVersion, int $actorUserId, ?GradebookSheetStatus $target = null, bool $asCommitteeChair = false): array
    {
        $note = $note === null ? null : trim($note);
        if ($action->needsNote() && ($note === null || $note === '')) {
            throw GradingException::noteRequired();
        }
        if ($lockVersion !== null && $lockVersion !== $sheet->lockVersion) {
            throw GradingException::staleSheet();
        }
        $this->assertMayTransition($ctx, $action, $actorUserId, $asCommitteeChair);
        $to = GradebookWorkflow::next($sheet->status, $action, $target);

        $affected = 0;
        $selfApproved = false;
        if ($action === SheetAction::Submitted) {
            // A teacher sends only while their entry is open, for every place on the sheet (DEC-077, phase 2).
            $policy = $this->teacherPolicy($ctx);
            if ($policy !== null && (! $policy->mayEnter(new DateTimeImmutable('now'))
                || array_filter($ctx->students, fn (StudentPlace $s): bool => ! $this->placeOpen($policy, $ctx, $s)) !== [])) {
                throw GradingException::entryClosed();
            }
            $this->assertComplete($ctx);
        }
        if ($action === SheetAction::Approved) {
            // Four eyes, except «مدير النظام» (PD-031): his own approval is marked on the sheet (self_approved).
            $selfApproved = $sheet->submittedBy === $actorUserId;
            if ($selfApproved && ! $this->authority->allows($actorUserId, $ctx->schoolId, GradingAbility::ApproveOwn)) {
                throw GradingException::ownApproval();
            }
            $affected = $this->store->finalizeMarks($ctx->schoolId, $ctx->academicYearId, $ctx->subjectId,
                array_keys($ctx->studentsById()), array_keys($ctx->leavesById()));
        }

        $stamp = match ($action) {
            SheetAction::Submitted => 'submitted',
            SheetAction::Taken => 'reviewed',
            SheetAction::Approved => 'approved',
            SheetAction::Locked => 'locked',
            default => null,
        };
        $this->store->updateSheet($sheet->id, $to, $stamp, $actorUserId, $note, $selfApproved);
        $this->store->addEvent($sheet->id, $ctx->schoolId, $action, $sheet->status, $to, $note, $affected, $actorUserId);

        return ['sheet_id' => $sheet->id, 'status' => $to->value, 'affected' => $affected];
    }

    /**
     * Corrects one mark of an approved or locked sheet: the old row is voided and the new one inserted finalized,
     * linked to it, with the reason (grades.correct).
     *
     * @return array<string, mixed>
     */
    public function correct(GradebookContext $ctx, SheetRecord $sheet, int $enrollmentId, int $itemId, ?string $value, string $reason, int $actorUserId): array
    {
        if (! $this->authority->allows($actorUserId, $ctx->schoolId, GradingAbility::Correct)) {
            throw GradingException::forbidden();
        }
        if (! $sheet->status->isFinal()) {
            throw GradingException::notFinal();
        }
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 500) {
            throw GradingException::reasonRequired();
        }
        $student = $ctx->studentsById()[$enrollmentId] ?? throw GradingException::notFound();
        $leaf = $ctx->leavesById()[$itemId] ?? throw GradingException::notFound();
        $mark = MarkParser::parse($value, (string) $leaf->maxScore);
        if ($mark->state === MarkState::Missing) {
            throw GradingException::invalidMark();
        }

        $old = $this->store->currentMarks($ctx->schoolId, $ctx->academicYearId, $ctx->subjectId, [$enrollmentId], [$itemId])[$enrollmentId][$itemId] ?? null;
        if ($old !== null && $old->mark->sameAs($mark)) {
            return ['sheet_id' => $sheet->id, 'grade_id' => $old->id, 'changed' => false];
        }
        if ($old !== null) {
            $this->store->voidMark($old->id, $ctx->academicYearId);
        }
        $id = $this->store->insertMark($student, $ctx->schoolId, $ctx->academicYearId, $ctx->subjectId, $ctx->plan->id, $leaf->id,
            $mark, (string) $leaf->maxScore, true, $old?->id, $reason, $actorUserId);
        $this->store->touchSheet($sheet->id);
        $this->store->addEvent($sheet->id, $ctx->schoolId, SheetAction::Corrected, $sheet->status, $sheet->status, $reason, 1, $actorUserId);

        return ['sheet_id' => $sheet->id, 'grade_id' => $id, 'changed' => true];
    }

    public function sheetFor(GradebookContext $ctx): ?SheetRecord
    {
        return $this->store->lockSheet($ctx->schoolId, $ctx->academicYearId, $ctx->period->id, $ctx->subjectId, $ctx->sectionId);
    }

    private function sheet(GradebookContext $ctx, int $actorUserId): SheetRecord
    {
        $sheet = $this->sheetFor($ctx);
        if ($sheet !== null) {
            return $sheet;
        }
        $sheet = $this->store->createSheet($ctx->schoolId, $ctx->academicYearId, $ctx->plan->id, $ctx->period->id, $ctx->subjectId, $ctx->sectionId, $actorUserId);
        $this->store->addEvent($sheet->id, $ctx->schoolId, SheetAction::Created, null, GradebookSheetStatus::Draft, null, 0, $actorUserId);

        return $sheet;
    }

    private function assertMayTransition(GradebookContext $ctx, SheetAction $action, int $actorUserId, bool $asCommitteeChair = false): void
    {
        // DEC-088: the committee desk's chair approves or returns as the chair — checked in the database now, never by a
        // permission the account holds (so the teacher portal keeps seeing only the teacher's own sheets).
        if ($asCommitteeChair && in_array($action, [SheetAction::Approved, SheetAction::Returned], true)
            && $this->committeeChair->isActiveChair($ctx->schoolId, $ctx->academicYearId, $actorUserId)) {
            return;
        }
        $allowed = match ($action) {
            SheetAction::Submitted => $ctx->enterAny || ($ctx->enterOwn && GradingCoverage::coversSection($ctx->assignments, $ctx->subjectId, $ctx->sectionId, $ctx->classId)),
            SheetAction::Taken, SheetAction::Approved, SheetAction::Returned, SheetAction::Locked => $this->authority->allows($actorUserId, $ctx->schoolId, GradingAbility::Approve),
            SheetAction::Reopened => $this->authority->allows($actorUserId, $ctx->schoolId, GradingAbility::Correct),
            default => false,
        };
        if (! $allowed) {
            throw GradingException::forbidden();
        }
    }

    /** Every required column of every student has a mark (a score, absent or excused) before the sheet is submitted. */
    private function assertComplete(GradebookContext $ctx): void
    {
        $required = array_values(array_filter($ctx->leaves, static fn (PlanItemSnapshot $l): bool => $l->isRequired));
        if ($ctx->students === []) {
            throw GradingException::incompleteSheet();
        }
        $current = $this->store->currentMarks($ctx->schoolId, $ctx->academicYearId, $ctx->subjectId,
            array_keys($ctx->studentsById()), array_map(static fn (PlanItemSnapshot $l): int => $l->id, $required));
        foreach ($ctx->students as $student) {
            foreach ($required as $leaf) {
                if (! isset($current[$student->enrollmentId][$leaf->id])) {
                    throw GradingException::incompleteSheet();
                }
            }
        }
    }

    /** A mark entered for the UI: empty for nothing. */
    public static function display(?Mark $mark): string
    {
        return $mark?->display() ?? '';
    }
}
