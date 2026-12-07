<?php

namespace App\Application\Grading\Support;

use App\Application\Grading\Contracts\DecisionStorePort;
use App\Application\Grading\Contracts\GradebookStorePort;
use App\Application\Grading\Contracts\GradingAuthorityPort;
use App\Application\Grading\Contracts\GradingSettingsStorePort;
use App\Domain\Grading\Exceptions\GradingException;
use App\Domain\Grading\Services\DecisionAllocator;
use App\Domain\Grading\ValueObjects\AdjustmentType;
use App\Domain\Grading\ValueObjects\GradingAbility;
use App\Domain\Grading\ValueObjects\StudentVerdict;
use App\Domain\Grading\ValueObjects\SubjectResultStatus;

/**
 * «توزيع درجات القرار» for one section (step 6 of the workflow): every subject of the section is calculated from its
 * approved marks WITHOUT the previous automatic decisions, each student's budget is allocated by
 * {@see DecisionAllocator::allocateForVerdict()} (the priorities first, only when the verdict gets better), the old
 * automatic decisions are cancelled and the new ones recorded as approved decisions in the name of the person who
 * applied them. The marks themselves never change.
 *
 * «النتائج النهائية ومعالجتها» (owner's request, 2026-12-07 — DEC-078):
 * - the budget is entered in the window and never exceeds the scheme's decision cap (no cap = the entered budget);
 * - the priorities (subject types or single subjects, 1 … n) and the budget are kept per school and year
 *   (grading.page_settings key `decision_marks`) — «احتساب الكل» uses the kept ones;
 * - a preview works it all out and writes nothing;
 * - after applying, the section's results are committed at once when the user may calculate.
 */
final class DecisionMarksService
{
    public const SETTINGS_KEY = 'decision_marks';

    /** The curriculum's subject types (curriculum.subject_types 1–4). */
    public const SUBJECT_TYPES = [1 => 'أساسي', 2 => 'اختصاص', 3 => 'عملي', 4 => 'نظري'];

    /** The default priorities: specialization, basic, practical, theory. */
    public const DEFAULT_PRIORITIES = [['kind' => 'type', 'id' => 2], ['kind' => 'type', 'id' => 1], ['kind' => 'type', 'id' => 3], ['kind' => 'type', 'id' => 4]];

    public const MAX_PRIORITIES = 12;

    public function __construct(
        private readonly GradebookStorePort $store,
        private readonly DecisionStorePort $decisions,
        private readonly ResultsService $results,
        private readonly GradingPlans $plans,
        private readonly GradingAuthorityPort $authority,
        private readonly GradingSettingsStorePort $settings,
    ) {}

    /**
     * The kept budget and priorities of the school and year (the defaults when none were kept).
     *
     * @return array{budget: ?string, priorities: list<array{kind: string, id: int}>}
     */
    public function settings(int $schoolId, int $academicYearId): array
    {
        $kept = $this->settings->find($schoolId, $academicYearId, self::SETTINGS_KEY)['settings'] ?? [];
        $budget = isset($kept['budget']) && is_string($kept['budget']) ? $kept['budget'] : null;
        $priorities = self::normalizePriorities($kept['priorities'] ?? null);

        return ['budget' => $budget, 'priorities' => $priorities ?? self::DEFAULT_PRIORITIES];
    }

    /**
     * Works the decision marks out for the section and writes nothing.
     *
     * @param  list<array{kind: string, id: int}>|null  $priorities
     * @return array<string, mixed>
     */
    public function preview(int $schoolId, int $academicYearId, int $sectionId, int $actorUserId, ?string $budget = null, ?array $priorities = null): array
    {
        if (! $this->authority->allows($actorUserId, $schoolId, GradingAbility::Decide)) {
            throw GradingException::forbidden();
        }
        $plan = $this->plan($schoolId, $academicYearId, $sectionId, $budget, $priorities);

        return ['section_id' => $sectionId, ...$plan['summary']];
    }

    /**
     * @param  list<array{kind: string, id: int}>|null  $priorities  null = the kept ones
     * @return array<string, mixed>
     */
    public function apply(int $schoolId, int $academicYearId, int $sectionId, int $actorUserId, ?string $budget = null, ?array $priorities = null, bool $commit = false): array
    {
        if (! $this->authority->allows($actorUserId, $schoolId, GradingAbility::Decide)) {
            throw GradingException::forbidden();
        }
        $plan = $this->plan($schoolId, $academicYearId, $sectionId, $budget, $priorities);
        if ($budget !== null || $priorities !== null) {
            $this->settings->put($schoolId, $academicYearId, self::SETTINGS_KEY, ['budget' => $plan['budget'], 'priorities' => $plan['priorities']], $actorUserId);
        }

        $cancelled = $this->decisions->cancelAutoDecisions($schoolId, $academicYearId, array_keys($plan['students']), $actorUserId);
        foreach ($plan['students'] as $enrollmentId => $s) {
            foreach ($s['given'] as $subjectId => $amount) {
                $rank = $s['ranks'][$subjectId] ?? null;
                $this->decisions->insertAdjustment([
                    'school_id' => $schoolId,
                    'academic_year_id' => $academicYearId,
                    'enrollment_id' => $enrollmentId,
                    'student_id' => $s['student_id'],
                    'subject_id' => $subjectId,
                    'adjustment_type' => AdjustmentType::Decision->value,
                    'amount' => $amount,
                    'reason' => 'قرار الدرجات: '.($rank === null ? 'دون أولوية' : 'الأولوية '.($rank + 1).' ('.$plan['labels'][$rank].')')
                        .' — الأقرب إلى النجاح أولًا ضمن '.$s['budget'].' درجات للطالب',
                    'reference' => DecisionStorePort::AUTO_REFERENCE,
                    'authority' => 'قرار المدرسة',
                    'status' => 2,
                    'requested_by' => null,
                    'decided_by' => $actorUserId,
                    'decided_at' => now(),
                    'decision_note' => 'تطبيق تلقائي',
                ]);
            }
        }

        // «اعتماد مباشر» (DEC-078): the section's results at once, for whoever may calculate.
        $written = null;
        if ($commit && $this->authority->allows($actorUserId, $schoolId, GradingAbility::Calculate)) {
            $written = 0;
            foreach ($plan['subjects'] as $subjectId) {
                $written += (int) $this->results->commit($schoolId, $academicYearId, $sectionId, $subjectId, $actorUserId)['written'];
            }
        }

        return [...$plan['summary'], 'cancelled' => $cancelled, 'written' => $written];
    }

    /**
     * @param  list<array{kind: string, id: int}>|null  $priorities
     * @return array{budget: ?string, priorities: list<array{kind: string, id: int}>, labels: list<string>, subjects: list<int>, students: array<int, array<string, mixed>>, summary: array<string, mixed>}
     */
    private function plan(int $schoolId, int $academicYearId, int $sectionId, ?string $budget, ?array $priorities): array
    {
        $kept = $this->settings($schoolId, $academicYearId);
        $budget ??= $kept['budget'];
        $priorities = $priorities === null ? $kept['priorities'] : (self::normalizePriorities($priorities) ?? throw GradingException::invalidInput());
        if ($budget !== null && (bccomp($budget, '0', 2) < 0 || bccomp($budget, '100', 2) > 0)) {
            throw GradingException::invalidAmount();
        }

        $subjects = $this->store->sectionSubjects($schoolId, $academicYearId, $sectionId);
        if ($subjects === []) {
            throw GradingException::noPlan();
        }
        $types = $this->store->subjectTypes($subjects);
        $rankOf = [];
        foreach ($subjects as $subjectId) {
            foreach ($priorities as $i => $p) {
                if (($p['kind'] === 'subject' && $p['id'] === $subjectId) || ($p['kind'] === 'type' && in_array($p['id'], $types[$subjectId] ?? [], true))) {
                    $rankOf[$subjectId] = $i;
                    break;
                }
            }
        }

        /** @var array<int, array<string, mixed>> $students */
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
                $students[$id] ??= ['student_id' => $row['student']->studentId, 'cap' => $cap, 'subjects' => []];
                if ($cap !== null && ($students[$id]['cap'] === null || bccomp($cap, $students[$id]['cap'], 2) < 0)) {
                    $students[$id]['cap'] = $cap;
                }
                $students[$id]['subjects'][] = [
                    'subject_id' => $subjectId,
                    'final' => $calc->status === SubjectResultStatus::Exempt ? null : $calc->finalScore,
                    'pass' => $calc->passScore,
                    'component_failed' => $calc->failedComponents !== [],
                    'rank' => $rankOf[$subjectId] ?? PHP_INT_MAX,
                    'failed' => $calc->status === SubjectResultStatus::Failed || $calc->status === SubjectResultStatus::Absent,
                    'incomplete' => $calc->status === SubjectResultStatus::Incomplete,
                ];
            }
        }

        $summary = ['students' => count($students), 'helped' => 0, 'given' => 0, 'marks' => '0.00', 'subjects' => count($subjects),
            'before' => [1 => 0, 2 => 0, 3 => 0, 4 => 0], 'after' => [1 => 0, 2 => 0, 3 => 0, 4 => 0]];
        foreach ($students as $enrollmentId => $s) {
            // The entered budget, never above the scheme's cap; neither = no decision marks (HOLD H3).
            $limit = match (true) {
                $budget !== null && $s['cap'] !== null => bccomp($budget, $s['cap'], 2) < 0 ? $budget : $s['cap'],
                $budget !== null => $budget,
                default => $s['cap'],
            };
            $failed = count(array_filter($s['subjects'], static fn (array $x): bool => $x['failed']));
            $incomplete = array_filter($s['subjects'], static fn (array $x): bool => $x['incomplete']) !== [];
            $given = $limit === null ? [] : DecisionAllocator::allocateForVerdict($s['subjects'], $limit);
            $students[$enrollmentId]['budget'] = $limit === null ? null : bcadd($limit, '0', 2);
            $students[$enrollmentId]['given'] = $given;
            $students[$enrollmentId]['ranks'] = array_intersect_key($rankOf, $given);
            $summary['before'][StudentVerdict::of($failed, $incomplete)->value]++;
            $summary['after'][StudentVerdict::of($failed - count($given), $incomplete)->value]++;
            if ($given !== []) {
                $summary['helped']++;
                $summary['given'] += count($given);
                foreach ($given as $amount) {
                    $summary['marks'] = bcadd($summary['marks'], $amount, 2);
                }
            }
        }

        $labels = array_map(static fn (array $p): string => $p['kind'] === 'type' ? (self::SUBJECT_TYPES[$p['id']] ?? '—') : 'مادة محددة', $priorities);

        return ['budget' => $budget === null ? null : bcadd($budget, '0', 2), 'priorities' => $priorities, 'labels' => $labels, 'subjects' => $subjects, 'students' => $students, 'summary' => $summary];
    }

    /**
     * @return list<array{kind: string, id: int}>|null null when the list is not a valid priority list
     */
    public static function normalizePriorities(mixed $raw): ?array
    {
        if (! is_array($raw) || $raw === [] || count($raw) > self::MAX_PRIORITIES) {
            return null;
        }
        $out = [];
        $seen = [];
        foreach ($raw as $p) {
            $kind = is_array($p) ? ($p['kind'] ?? null) : null;
            $id = is_array($p) ? (int) ($p['id'] ?? 0) : 0;
            if (! in_array($kind, ['type', 'subject'], true) || $id < 1 || ($kind === 'type' && ! isset(self::SUBJECT_TYPES[$id]))) {
                return null;
            }
            if (isset($seen[$kind.$id])) {
                continue;
            }
            $seen[$kind.$id] = true;
            $out[] = ['kind' => $kind, 'id' => $id];
        }

        return $out;
    }
}
