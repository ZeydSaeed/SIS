<?php

namespace App\Application\Grading\Queries;

use App\Application\Grading\Contracts\StudentProfileReadPort;
use App\Domain\Attendance\Services\AttendanceStatistics;

/**
 * «النتائج النهائية للطلاب» › a student's result (owner's request, 2026-12-08): attendance beside the marks — the
 * counts and rates (one formula: {@see AttendanceStatistics}), absences per subject, the latest absences with their
 * notes, the attendance alerts («الإنذارات»: open and all), the excuses and the guardians. Read only.
 */
final class GetStudentProfileHandler
{
    private const RECENT = 15;

    /** Alerts still to act on: open (1) or acknowledged (2). */
    private const OPEN_ALERTS = [1, 2];

    public function __construct(private readonly StudentProfileReadPort $reads) {}

    /**
     * @param  array{enrollment_id: int, student_id: int}  $student
     * @return array<string, mixed>
     */
    public function handle(int $schoolId, int $academicYearId, array $student): array
    {
        $counts = $this->reads->attendance($schoolId, $academicYearId, (int) $student['enrollment_id']);
        $alerts = $this->reads->alerts($schoolId, $academicYearId, (int) $student['student_id']);
        $excuses = $this->reads->excuses($schoolId, $academicYearId, (int) $student['enrollment_id']);

        return [
            'student_id' => (int) $student['student_id'],
            'attendance' => [...$counts, ...AttendanceStatistics::rates($counts)],
            'subjects' => $this->reads->subjectAbsences($schoolId, $academicYearId, (int) $student['enrollment_id']),
            'recent' => $this->reads->recentRecords($schoolId, $academicYearId, (int) $student['enrollment_id'], self::RECENT),
            'alerts' => $alerts,
            'open_alerts' => count(array_filter($alerts, static fn (array $a): bool => in_array($a['status'], self::OPEN_ALERTS, true))),
            'excuses' => $excuses,
            'guardians' => $this->reads->guardians((int) $student['student_id']),
        ];
    }
}
