<?php

namespace App\Application\Grading\Support;

use App\Application\Grading\Contracts\DecisionStorePort;
use App\Application\Grading\Contracts\GradebookStorePort;
use App\Application\Grading\Contracts\GradingAuthorityPort;
use App\Domain\Grading\Exceptions\GradingException;
use App\Domain\Grading\Services\DecisionAllocator;
use App\Domain\Grading\ValueObjects\AdjustmentType;
use App\Domain\Grading\ValueObjects\GradingAbility;
use App\Domain\Grading\ValueObjects\SubjectResultStatus;

/**
 * «تطبيق قرار الدرجات» for one section (step 6 of the workflow): every subject of the section is calculated from its
 * approved marks WITHOUT the previous automatic decisions, each student's budget (the scheme's decision cap) is
 * allocated by {@see DecisionAllocator}, the old automatic decisions are cancelled and the new ones recorded as
 * approved decisions in the name of the person who applied them. The marks themselves never change.
 */
final class DecisionMarksService
{
    public function __construct(
        private readonly GradebookStorePort $store,
        private readonly DecisionStorePort $decisions,
        private readonly ResultsService $results,
        private readonly GradingPlans $plans,
        private readonly GradingAuthorityPort $authority,
    ) {}

    /** @return array<string, mixed> */
    public function apply(int $schoolId, int $academicYearId, int $sectionId, int $actorUserId): array
    {
        if (! $this->authority->allows($actorUserId, $schoolId, GradingAbility::Decide)) {
            throw GradingException::forbidden();
        }
        $subjects = $this->store->sectionSubjects($schoolId, $academicYearId, $sectionId);
        if ($subjects === []) {
            throw GradingException::noPlan();
        }

        /** @var array<int, array{student_id: int, budget: ?string, subjects: list<array<string, mixed>>}> $students */
        $students = [];
        foreach ($subjects as $subjectId) {
            $out = $this->results->calculate($schoolId, $academicYearId, $sectionId, $subjectId, false);
            if ($out['not_final'] > 0) {
                throw GradingException::notApproved($out['not_final']);
            }
            foreach ($out['rows'] as $row) {
                $calc = $row['calc'];
                $id = $row['student']->enrollmentId;
                $cap = $this->plans->plan($row['plan_id'], $schoolId)?->decisionCap;
                $students[$id] ??= ['student_id' => $row['student']->studentId, 'budget' => $cap, 'subjects' => []];
                if ($cap !== null && ($students[$id]['budget'] === null || bccomp($cap, $students[$id]['budget'], 2) < 0)) {
                    $students[$id]['budget'] = $cap;
                }
                $students[$id]['subjects'][] = [
                    'subject_id' => $subjectId,
                    'final' => $calc->status === SubjectResultStatus::Exempt ? null : $calc->finalScore,
                    'pass' => $calc->passScore,
                    'component_failed' => $calc->failedComponents !== [],
                ];
            }
        }

        $cancelled = $this->decisions->cancelAutoDecisions($schoolId, $academicYearId, array_keys($students), $actorUserId);
        $given = 0;
        $helped = 0;
        $total = '0.00';
        foreach ($students as $enrollmentId => $s) {
            if ($s['budget'] === null) {
                continue; // HOLD: no decision cap set in the scheme → no decision marks.
            }
            $allocation = DecisionAllocator::allocate($s['subjects'], $s['budget']);
            foreach ($allocation as $subjectId => $amount) {
                $this->decisions->insertAdjustment([
                    'school_id' => $schoolId,
                    'academic_year_id' => $academicYearId,
                    'enrollment_id' => $enrollmentId,
                    'student_id' => $s['student_id'],
                    'subject_id' => $subjectId,
                    'adjustment_type' => AdjustmentType::Decision->value,
                    'amount' => $amount,
                    'reason' => 'قرار الدرجات: أقرب مادة إلى النجاح أولًا ضمن '.$s['budget'].' درجات للطالب',
                    'reference' => DecisionStorePort::AUTO_REFERENCE,
                    'authority' => 'قرار المدرسة',
                    'status' => 2,
                    'requested_by' => null,
                    'decided_by' => $actorUserId,
                    'decided_at' => now(),
                    'decision_note' => 'تطبيق تلقائي',
                ]);
                $given++;
                $total = bcadd($total, $amount, 2);
            }
            if ($allocation !== []) {
                $helped++;
            }
        }

        return ['students' => count($students), 'helped' => $helped, 'given' => $given, 'marks' => $total, 'cancelled' => $cancelled, 'subjects' => count($subjects)];
    }
}
