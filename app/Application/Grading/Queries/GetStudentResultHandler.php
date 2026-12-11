<?php

namespace App\Application\Grading\Queries;

use App\Application\Grading\Contracts\StudentResultReadPort;
use App\Application\Grading\Support\StudentResultMath;
use App\Domain\Grading\Services\ResultTrace;
use App\Domain\Grading\Services\StudentStanding;
use App\Domain\Grading\ValueObjects\SubjectResultStatus;

/**
 * «نتيجة الطالب» (owner's request, 2026-12-05): the student and their place, each subject (marks, decision,
 * exemption, teacher), the total, the average, the failed subjects, the rank in the section and in the class, and the
 * individual and general exemptions that reach the student. Built only from the current recorded results.
 */
final class GetStudentResultHandler
{
    /** The view key of the final result (the periods are keyed by their title paths). */
    public const FINAL = 'final';

    public function __construct(private readonly StudentResultReadPort $reads) {}

    /** @return array<string, mixed>|null null when the enrollment is not one of this school-year's */
    public function handle(GetStudentResultQuery $query): ?array
    {
        $student = $this->reads->student($query->schoolId, $query->academicYearId, $query->enrollmentId);
        if ($student === null) {
            return null;
        }
        $results = $this->reads->results($query->schoolId, $query->academicYearId, $query->enrollmentId);
        $exemptions = $this->reads->exemptions($query->schoolId, $query->academicYearId, $query->enrollmentId,
            $student['department_id'], $student['class_id'], $student['section_id']);
        $teachers = StudentResultMath::teacherNames($this->reads->teachers($query->schoolId, $query->academicYearId, $student['branch_id'],
            $student['department_id'], $student['class_id'], $student['section_id'], array_column($results, 'subject_id')));
        $exemptionById = array_column($exemptions, null, 'id');

        // The periods the student's schemes record (owner's requests, 2026-12-05): «النهائية» and / or several periods,
        // each by its title path; one column of marks and one column of statistics each, in the scheme's order.
        $found = [];
        foreach ($results as $r) {
            foreach (array_keys(ResultTrace::periods($r['nodes'])) as $path) {
                $found[$path] = true;
            }
        }
        $periodList = StudentResultMath::periodList(array_keys($found));
        $wanted = array_flip($query->periods);
        $chosen = array_values(array_filter(
            [self::FINAL, ...array_column($periodList, 'key')],
            static fn (string $key): bool => isset($wanted[$key]),
        ));
        if ($chosen === []) {
            $chosen = [self::FINAL];
        }
        $byKey = array_column($periodList, null, 'key');
        $needsNodes = $chosen !== [self::FINAL];
        $cohort = $this->reads->cohort($query->schoolId, $query->academicYearId, $student['class_id'], $student['branch_id'], $needsNodes);
        $calculated = array_filter(array_column($results, 'calculated_at'));

        $views = [];
        $marksOf = [];
        foreach ($chosen as $key) {
            $period = $key === self::FINAL ? null : $key;
            // The mark each subject shows: the final result, or the period's mark from the result's trace.
            $marks = array_map(static fn (array $r): array => StudentResultMath::mark($r, $period), $results);
            $marksOf[$key] = $marks;
            $summary = StudentStanding::summarize(array_map(StudentResultMath::scored(...), $marks));
            $ranks = StudentResultMath::ranks($cohort, $student, $period);
            $failedIds = array_flip($summary['failed']);
            $views[] = [
                'key' => $key,
                'label' => $period === null ? null : $byKey[$key]['label'],
                'path' => $period === null ? null : $byKey[$key]['path'],
                'summary' => [
                    'subjects' => count($results),
                    'counted' => $summary['counted'],
                    'total' => $summary['total'],
                    'max_total' => $summary['max_total'],
                    'average' => $summary['average'],
                    'passed' => count(array_filter($marks, static fn (array $r): bool => $r['status'] === SubjectResultStatus::Passed->value)),
                    'failed' => array_values(array_map(
                        static fn (array $r): array => ['subject_id' => $r['subject_id'], 'subject_name' => $r['subject_name'], 'final_score' => $r['final_score'], 'max_score' => $r['max_score'], 'status' => $r['status']],
                        array_filter($marks, static fn (array $r): bool => isset($failedIds[$r['subject_id']])),
                    )),
                    ...$ranks,
                    'calculated_at' => $calculated === [] ? null : max($calculated),
                ],
            ];
        }

        $subjects = [];
        foreach ($results as $i => $r) {
            $applied = $r['exemption_id'] === null ? null : ($exemptionById[$r['exemption_id']] ?? null);
            $subjects[] = [
                // One mark per chosen view, in the views' order.
                'marks' => array_map(
                    static fn (string $key): array => ['score' => $marksOf[$key][$i]['final_score'], 'max' => $marksOf[$key][$i]['max_score'], 'status' => $marksOf[$key][$i]['status']],
                    $chosen,
                ),
                'subject_id' => $r['subject_id'],
                'subject_name' => $r['subject_name'],
                'plan_name' => $r['plan_name'],
                'teachers' => $teachers[$r['subject_id']] ?? [],
                'raw_score' => $r['raw_score'],
                'adjustment_total' => $r['adjustment_total'],
                'final_score' => $r['final_score'],
                'max_score' => $r['max_score'],
                'pass_score' => $r['pass_score'],
                'status' => $r['status'],
                'exemption' => $r['exemption_id'] === null ? null : [
                    'id' => $r['exemption_id'],
                    'kind' => $applied === null ? null : ($applied['enrollment_id'] === null ? 'general' : 'individual'),
                    'level' => $applied === null ? null : StudentResultMath::level($applied),
                    'method' => $r['exemption_method'],
                    'score' => $r['exemption_score'],
                ],
            ];
        }
        $appliedIds = array_flip(array_values(array_filter(array_column($results, 'exemption_id'))));
        $exemptionRow = static fn (array $x): array => [
            'id' => $x['id'],
            'subject_name' => $x['subject_name'],
            'level' => StudentResultMath::level($x),
            'method' => $x['method'],
            'score' => $x['score'],
            'reason' => $x['reason'],
            'reference' => $x['reference'],
            'decided_at' => $x['decided_at'],
            'applied' => isset($appliedIds[$x['id']]),
        ];

        return [
            'student' => $student,
            'periods' => $periodList,
            'views' => $views,
            'subjects' => $subjects,
            // The first view's statistics (the final result unless only periods are chosen) — the CSV download.
            'summary' => $views[0]['summary'],
            'exemptions' => [
                'individual' => array_values(array_map($exemptionRow, array_filter($exemptions, static fn (array $x): bool => $x['enrollment_id'] !== null))),
                'general' => array_values(array_map($exemptionRow, array_filter($exemptions, static fn (array $x): bool => $x['enrollment_id'] === null))),
            ],
        ];
    }
}
