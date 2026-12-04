<?php

namespace App\Application\Grading\Support;

use App\Application\Grading\Contracts\DecisionStorePort;
use App\Application\Grading\Contracts\GradebookStorePort;
use App\Application\Grading\Contracts\ResultStorePort;
use App\Domain\Exams\Data\PlanItemSnapshot;
use App\Domain\Exams\ValueObjects\AssessmentPlanStatus;
use App\Domain\Grading\Data\CalcSettings;
use App\Domain\Grading\Data\Mark;
use App\Domain\Grading\Data\StoredMark;
use App\Domain\Grading\Data\StudentPlace;
use App\Domain\Grading\Exceptions\GradingException;
use App\Domain\Grading\Services\GradeCalculator;
use App\Domain\Grading\ValueObjects\SubjectResultStatus;

/**
 * Subject results of one section (ADR-026 §C): each student is calculated with the active plan that applies to them,
 * from the official marks, the approved adjustments and the approved exemption. A preview writes nothing; a commit
 * needs every mark it uses to be approved (finalized), records a run, and replaces a student's current result only
 * when its inputs changed (same fingerprint = nothing new).
 */
final class ResultsService
{
    public function __construct(
        private readonly GradebookStorePort $store,
        private readonly DecisionStorePort $decisions,
        private readonly ResultStorePort $results,
        private readonly GradingPlans $plans,
    ) {}

    /**
     * @return array{rows: list<array<string, mixed>>, counts: array<string, int>, not_final: int, plans: list<int>}
     */
    public function calculate(int $schoolId, int $academicYearId, int $sectionId, int $subjectId, bool $withAutoDecisions = true): array
    {
        $section = $this->store->section($schoolId, $sectionId);
        if ($section === null || $section['academic_year_id'] !== $academicYearId || ! $this->store->subjectExists($subjectId)) {
            throw GradingException::notFound();
        }
        $roster = $this->store->sectionRoster($schoolId, $academicYearId, $sectionId);
        $planOf = $this->plans->resolve($schoolId, $academicYearId, $subjectId, $roster);
        $passGrade = $this->store->subjectPassGrade($subjectId);
        $enrollmentIds = array_map(static fn (StudentPlace $s): int => $s->enrollmentId, $roster);
        $adjustments = $this->decisions->approvedAdjustments($schoolId, $academicYearId, $subjectId, $enrollmentIds, $withAutoDecisions);
        $exemptions = $this->decisions->approvedExemptions($schoolId, $academicYearId, $subjectId, $roster);

        $rows = [];
        $notFinal = 0;
        $counts = ['students' => 0, 'complete' => 0, 'incomplete' => 0, 'passed' => 0, 'failed' => 0];
        $usedPlans = [];
        foreach ($roster as $student) {
            $planId = $planOf[$student->enrollmentId] ?? null;
            $plan = $planId === null ? null : $this->plans->plan($planId, $schoolId);
            if ($plan === null || $plan->status !== AssessmentPlanStatus::Active) {
                continue;
            }
            $usedPlans[$plan->id] = true;
            $items = $this->plans->items($plan->id);
            $parents = array_flip(array_filter(array_map(static fn (PlanItemSnapshot $c): ?int => $c->parentId, $items)));
            $leafIds = [];
            foreach ($items as $i) {
                if (! isset($parents[$i->id])) {
                    $leafIds[] = $i->id;
                }
            }
            $stored = $this->store->currentMarks($schoolId, $academicYearId, $subjectId, [$student->enrollmentId], $leafIds)[$student->enrollmentId] ?? [];
            $marks = array_map(static fn (StoredMark $m): Mark => new Mark($m->mark->state, $m->mark->score, $m->id), $stored);
            $notFinal += count(array_filter($stored, static fn (StoredMark $m): bool => ! $m->finalized));

            $calc = GradeCalculator::calculate(
                $items,
                $marks,
                new CalcSettings($plan->passScore, $passGrade, $plan->decimals, $plan->decisionCap),
                $adjustments[$student->enrollmentId] ?? [],
                $exemptions[$student->enrollmentId] ?? null,
            );
            $counts['students']++;
            $counts[$calc->status === SubjectResultStatus::Incomplete ? 'incomplete' : 'complete']++;
            if ($calc->status === SubjectResultStatus::Passed) {
                $counts['passed']++;
            } elseif ($calc->status === SubjectResultStatus::Failed || $calc->status === SubjectResultStatus::Absent) {
                $counts['failed']++;
            }
            $rows[] = ['student' => $student, 'plan_id' => $plan->id, 'calc' => $calc];
        }

        return ['rows' => $rows, 'counts' => $counts, 'not_final' => $notFinal, 'plans' => array_keys($usedPlans)];
    }

    /**
     * @return array<string, mixed>
     */
    public function commit(int $schoolId, int $academicYearId, int $sectionId, int $subjectId, int $actorUserId): array
    {
        $out = $this->calculate($schoolId, $academicYearId, $sectionId, $subjectId);
        if ($out['rows'] === []) {
            throw GradingException::noPlan();
        }
        if ($out['not_final'] > 0) {
            throw GradingException::notApproved($out['not_final']);
        }

        $enrollmentIds = array_map(static fn (array $r): int => $r['student']->enrollmentId, $out['rows']);
        $current = $this->results->currentFingerprints($schoolId, $academicYearId, $subjectId, $enrollmentIds);
        $changed = array_values(array_filter($out['rows'], static fn (array $r): bool => ($current[$r['student']->enrollmentId] ?? null) !== $r['calc']->fingerprint));

        $runId = $this->results->insertRun($schoolId, $academicYearId, $out['plans'][0], $subjectId, $sectionId, $out['counts'], $actorUserId);
        $this->results->supersede($schoolId, $academicYearId, $subjectId, array_map(static fn (array $r): int => $r['student']->enrollmentId, $changed));
        foreach ($changed as $r) {
            $calc = $r['calc'];
            $this->results->insertResult([
                'school_id' => $schoolId,
                'academic_year_id' => $academicYearId,
                'run_id' => $runId,
                'plan_id' => $r['plan_id'],
                'enrollment_id' => $r['student']->enrollmentId,
                'student_id' => $r['student']->studentId,
                'subject_id' => $subjectId,
                'section_id' => $sectionId,
                'raw_score' => $calc->rawScore,
                'adjustment_total' => $calc->adjustmentTotal,
                'final_score' => $calc->finalScore,
                'max_score' => $calc->maxScore,
                'pass_score' => $calc->passScore,
                'status' => $calc->status->value,
                'input_fingerprint' => $calc->fingerprint,
                'trace' => json_encode($calc->trace, JSON_UNESCAPED_UNICODE),
                'calculated_by' => $actorUserId,
            ]);
        }

        return ['run_id' => $runId, 'written' => count($changed), 'unchanged' => count($out['rows']) - count($changed), 'counts' => $out['counts']];
    }
}
