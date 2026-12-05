<?php

namespace App\Application\Grading\Queries;

use App\Application\Grading\Contracts\StudentResultReadPort;
use App\Domain\Grading\Data\ScoredSubject;
use App\Domain\Grading\Services\StudentStanding;
use App\Domain\Grading\ValueObjects\SubjectResultStatus;

/**
 * «نتيجة الطالب» (owner's request, 2026-12-05): the student and their place, each subject (marks, decision,
 * exemption, teacher), the total, the average, the failed subjects, the rank in the section and in the class, and the
 * individual and general exemptions that reach the student. Built only from the current recorded results.
 */
final class GetStudentResultHandler
{
    private const MAIN_TEACHER = 1;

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
        $teachers = self::teacherNames($this->reads->teachers($query->schoolId, $query->academicYearId, $student['branch_id'],
            $student['department_id'], $student['class_id'], $student['section_id'], array_column($results, 'subject_id')));
        $exemptionById = array_column($exemptions, null, 'id');

        $summary = StudentStanding::summarize(array_map(self::scored(...), $results));
        $ranks = $this->ranks($query, $student);

        $subjects = [];
        foreach ($results as $r) {
            $applied = $r['exemption_id'] === null ? null : ($exemptionById[$r['exemption_id']] ?? null);
            $subjects[] = [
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
                    'level' => $applied === null ? null : self::level($applied),
                    'method' => $r['exemption_method'],
                    'score' => $r['exemption_score'],
                ],
            ];
        }
        $failedIds = array_flip($summary['failed']);
        $failed = array_values(array_map(
            static fn (array $r): array => ['subject_id' => $r['subject_id'], 'subject_name' => $r['subject_name'], 'final_score' => $r['final_score'], 'max_score' => $r['max_score'], 'status' => $r['status']],
            array_filter($results, static fn (array $r): bool => isset($failedIds[$r['subject_id']])),
        ));
        $appliedIds = array_flip(array_values(array_filter(array_column($results, 'exemption_id'))));
        $exemptionRow = static fn (array $x): array => [
            'id' => $x['id'],
            'subject_name' => $x['subject_name'],
            'level' => self::level($x),
            'method' => $x['method'],
            'score' => $x['score'],
            'reason' => $x['reason'],
            'reference' => $x['reference'],
            'decided_at' => $x['decided_at'],
            'applied' => isset($appliedIds[$x['id']]),
        ];
        $calculated = array_filter(array_column($results, 'calculated_at'));

        return [
            'student' => $student,
            'subjects' => $subjects,
            'summary' => [
                'subjects' => count($results),
                'counted' => $summary['counted'],
                'total' => $summary['total'],
                'max_total' => $summary['max_total'],
                'average' => $summary['average'],
                'passed' => count(array_filter($results, static fn (array $r): bool => $r['status'] === SubjectResultStatus::Passed->value)),
                'failed' => $failed,
                'section_rank' => $ranks['section_rank'],
                'section_ranked' => $ranks['section_ranked'],
                'class_rank' => $ranks['class_rank'],
                'class_ranked' => $ranks['class_ranked'],
                'calculated_at' => $calculated === [] ? null : max($calculated),
            ],
            'exemptions' => [
                'individual' => array_values(array_map($exemptionRow, array_filter($exemptions, static fn (array $x): bool => $x['enrollment_id'] !== null))),
                'general' => array_values(array_map($exemptionRow, array_filter($exemptions, static fn (array $x): bool => $x['enrollment_id'] === null))),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $student
     * @return array{section_rank: ?int, section_ranked: int, class_rank: ?int, class_ranked: int}
     */
    private function ranks(GetStudentResultQuery $query, array $student): array
    {
        $byStudent = [];
        $sectionOf = [];
        foreach ($this->reads->cohort($query->schoolId, $query->academicYearId, $student['class_id'], $student['branch_id']) as $row) {
            $byStudent[$row['enrollment_id']][] = self::scored($row);
            $sectionOf[$row['enrollment_id']] = $row['section_id'];
        }
        $averages = array_map(static fn (array $subjects): ?string => StudentStanding::summarize($subjects)['average'], $byStudent);
        $classRanks = StudentStanding::ranks($averages);
        $sectionRanks = StudentStanding::ranks(array_filter(
            $averages,
            static fn (int $enrollmentId): bool => $sectionOf[$enrollmentId] === $student['section_id'],
            ARRAY_FILTER_USE_KEY,
        ));
        $id = $student['enrollment_id'];

        return [
            'section_rank' => $sectionRanks[$id] ?? null,
            'section_ranked' => count($sectionRanks),
            'class_rank' => $classRanks[$id] ?? null,
            'class_ranked' => count($classRanks),
        ];
    }

    /** @param array{subject_id: int, final_score: ?string, max_score: string, status: int} $row */
    private static function scored(array $row): ScoredSubject
    {
        return new ScoredSubject($row['subject_id'], $row['final_score'], $row['max_score'], SubjectResultStatus::from($row['status']));
    }

    /**
     * The main teachers of each subject (the assistants when no main teacher covers the place).
     *
     * @param  list<array{subject_id: int, teacher_name: string, role: int}>  $rows
     * @return array<int, list<string>>
     */
    private static function teacherNames(array $rows): array
    {
        $main = [];
        $other = [];
        foreach ($rows as $r) {
            if ($r['role'] === self::MAIN_TEACHER) {
                $main[$r['subject_id']][$r['teacher_name']] = true;
            } else {
                $other[$r['subject_id']][$r['teacher_name']] = true;
            }
        }
        $out = [];
        foreach ($main + $other as $subjectId => $_) {
            $out[$subjectId] = array_keys($main[$subjectId] ?? $other[$subjectId]);
        }

        return $out;
    }

    /** @param array{enrollment_id: ?int, department_id: ?int, class_id: ?int, section_id: ?int} $x  individual | section | class | department | school */
    private static function level(array $x): string
    {
        return match (true) {
            $x['enrollment_id'] !== null => 'individual',
            $x['section_id'] !== null => 'section',
            $x['class_id'] !== null => 'class',
            $x['department_id'] !== null => 'department',
            default => 'school',
        };
    }
}
