<?php

namespace App\Application\Grading\Queries;

use App\Application\Grading\Contracts\StudentResultReadPort;
use App\Domain\Grading\Services\ExamExemption;
use App\Domain\Grading\ValueObjects\StudentVerdict;
use App\Domain\Grading\ValueObjects\SubjectResultStatus;

/**
 * «نتيجة الطالب» › what «النتائج النهائية ومعالجتها» shows of the student (owner's request, 2026-12-08 — DEC-078):
 * the verdict (ناجح / مكمل / راسب / غير مكتمل), the subjects to resit or failed with their marks, who approved each
 * subject's marks («المدقق») and every decision / addition with its details. Built from a result already read by
 * {@see GetStudentResultHandler} (its student and subjects), plus two reads; kept apart so that handler does not grow.
 */
final class GetStudentResultDetailsHandler
{
    public function __construct(private readonly StudentResultReadPort $reads) {}

    /**
     * @param  array{student: array<string, mixed>, subjects: list<array<string, mixed>>}  $result
     * @return array{verdict: int, failed: list<array<string, mixed>>, approvers: array<int, list<string>>, approver_names: list<string>, decisions: list<array<string, mixed>>}
     */
    public function handle(int $schoolId, int $academicYearId, array $result): array
    {
        $student = $result['student'];
        $failed = [];
        // No calculated subject yet: no verdict either.
        $incomplete = $result['subjects'] === [];
        foreach ($result['subjects'] as $s) {
            $status = SubjectResultStatus::tryFrom((int) $s['status']);
            if ($status === SubjectResultStatus::Failed || $status === SubjectResultStatus::Absent) {
                $failed[] = ['subject_id' => $s['subject_id'], 'subject_name' => $s['subject_name'], 'final_score' => $s['final_score'], 'max_score' => $s['max_score'], 'status' => $s['status']];
            }
            $incomplete = $incomplete || $status === SubjectResultStatus::Incomplete;
        }
        $approvers = $this->reads->approvers($schoolId, $academicYearId, (int) $student['section_id'], array_map(static fn (array $s): int => (int) $s['subject_id'], $result['subjects']));
        $names = [];
        foreach ($approvers as $list) {
            foreach ($list as $name) {
                $names[$name] = true;
            }
        }

        // «إعفاء عام» (DEC-080): every subject's final mark above 75 and the average above 90.
        $counted = array_values(array_map(
            static fn (array $s): array => ['final' => (string) $s['final_score'], 'max' => (string) $s['max_score']],
            array_filter($result['subjects'], static fn (array $s): bool => $s['final_score'] !== null),
        ));
        $average = $result['summary']['average'] ?? null;

        return [
            'verdict' => StudentVerdict::of(count($failed), $incomplete)->value,
            'general_exemption' => ! $incomplete && ExamExemption::general($counted, $average === null ? null : (string) $average),
            'failed' => $failed,
            'approvers' => $approvers,
            'approver_names' => array_keys($names),
            'decisions' => $this->reads->adjustments($schoolId, $academicYearId, (int) $student['enrollment_id']),
        ];
    }
}
