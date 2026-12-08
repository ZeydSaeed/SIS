<?php

namespace App\Application\Grading\Contracts;

/**
 * «النتائج النهائية للطلاب» › a student's result (owner's request, 2026-12-08): what the attendance and the student
 * records hold of the student beside the marks — attendance counts, absences per subject, recent absences with their
 * notes, attendance alerts («الإنذارات»), excuses and guardians. Read only; scoped to school + year.
 *
 * Attendance counts follow the attendance reports' rule: a decided status (> 0), the lesson not cancelled, the sheet
 * not rejected.
 */
interface StudentProfileReadPort
{
    /** @return array{present: int, absent: int, late: int, excused: int, left_early: int, last_absence: ?string} */
    public function attendance(int $schoolId, int $academicYearId, int $enrollmentId): array;

    /** @return list<array{subject_name: string, absent: int, excused: int, late: int, decided: int}> subjects with at least one absence or lateness */
    public function subjectAbsences(int $schoolId, int $academicYearId, int $enrollmentId): array;

    /** @return list<array{date: string, subject_name: ?string, status: int, minutes_late: ?int, notes: ?string}> the latest absences, latenesses and notes */
    public function recentRecords(int $schoolId, int $academicYearId, int $enrollmentId, int $limit): array;

    /** @return list<array{rule_code: string, severity: int, status: int, period_start: string, period_end: string, metric: string, threshold: string}> */
    public function alerts(int $schoolId, int $academicYearId, int $studentId): array;

    /** @return list<array{date_from: string, date_to: string, excuse_type: int, status: int, reason: string}> */
    public function excuses(int $schoolId, int $academicYearId, int $enrollmentId): array;

    /** @return list<array{full_name: string, phone: ?string, email: ?string, occupation: ?string, is_primary: bool, is_emergency_contact: bool}> */
    public function guardians(int $studentId): array;
}
