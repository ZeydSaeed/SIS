<?php

namespace App\Infrastructure\Persistence\Grading;

use App\Application\Grading\Contracts\StudentProfileReadPort;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Reads of the student's attendance, alerts, excuses and guardians for «النتائج النهائية للطلاب» (explicit columns). */
final class EloquentStudentProfileReader implements StudentProfileReadPort
{
    private const COUNTS = 'COUNT(*) FILTER (WHERE r.status = 1) AS present, COUNT(*) FILTER (WHERE r.status = 2) AS absent,
        COUNT(*) FILTER (WHERE r.status = 3) AS late, COUNT(*) FILTER (WHERE r.status = 4) AS excused,
        COUNT(*) FILTER (WHERE r.status = 5) AS left_early';

    public function attendance(int $schoolId, int $academicYearId, int $enrollmentId): array
    {
        $row = (array) $this->counted($schoolId, $academicYearId, $enrollmentId)
            ->selectRaw(self::COUNTS.', MAX(r.attendance_date) FILTER (WHERE r.status IN (2, 4))::text AS last_absence')
            ->first();

        return [
            'present' => (int) ($row['present'] ?? 0),
            'absent' => (int) ($row['absent'] ?? 0),
            'late' => (int) ($row['late'] ?? 0),
            'excused' => (int) ($row['excused'] ?? 0),
            'left_early' => (int) ($row['left_early'] ?? 0),
            'last_absence' => isset($row['last_absence']) ? (string) $row['last_absence'] : null,
        ];
    }

    public function subjectAbsences(int $schoolId, int $academicYearId, int $enrollmentId): array
    {
        return array_values($this->counted($schoolId, $academicYearId, $enrollmentId)
            ->join('curriculum.subjects as subj', 'subj.id', '=', 's.subject_id')
            ->groupBy('s.subject_id', 'subj.name')
            ->havingRaw('COUNT(*) FILTER (WHERE r.status IN (2, 3, 4)) > 0')
            ->selectRaw('subj.name AS subject_name, COUNT(*) FILTER (WHERE r.status = 2) AS absent, COUNT(*) FILTER (WHERE r.status = 4) AS excused,
                COUNT(*) FILTER (WHERE r.status = 3) AS late, COUNT(*) AS decided')
            ->orderByRaw('COUNT(*) FILTER (WHERE r.status IN (2, 4)) DESC, subj.name')
            ->get()
            ->map(static fn (object $r): array => [
                'subject_name' => (string) $r->subject_name,
                'absent' => (int) $r->absent,
                'excused' => (int) $r->excused,
                'late' => (int) $r->late,
                'decided' => (int) $r->decided,
            ])->values()->all());
    }

    public function recentRecords(int $schoolId, int $academicYearId, int $enrollmentId, int $limit): array
    {
        return array_values($this->counted($schoolId, $academicYearId, $enrollmentId)
            ->leftJoin('curriculum.subjects as subj', 'subj.id', '=', 's.subject_id')
            ->where(static fn (Builder $q) => $q->whereIn('r.status', [2, 3, 4, 5])->orWhere(static fn (Builder $n) => $n->whereNotNull('r.notes')->where('r.notes', '<>', '')))
            ->orderByDesc('r.attendance_date')->orderByDesc('r.id')
            ->limit($limit)
            ->get(['r.attendance_date', 'subj.name as subject_name', 'r.status', 'r.minutes_late', 'r.notes'])
            ->map(static fn (object $r): array => [
                'date' => (string) $r->attendance_date,
                'subject_name' => $r->subject_name === null ? null : (string) $r->subject_name,
                'status' => (int) $r->status,
                'minutes_late' => $r->minutes_late === null ? null : (int) $r->minutes_late,
                'notes' => $r->notes === null || trim((string) $r->notes) === '' ? null : (string) $r->notes,
            ])->values()->all());
    }

    public function alerts(int $schoolId, int $academicYearId, int $studentId): array
    {
        return array_values(DB::table('attendance.alerts')
            ->where('school_id', $schoolId)->where('academic_year_id', $academicYearId)
            ->where('subject_type', 'student')->where('subject_id', $studentId)
            ->orderByDesc('period_end')->orderByDesc('id')
            ->limit(50)
            ->get(['rule_code', 'severity', 'status', 'period_start', 'period_end', 'metric', 'threshold'])
            ->map(static fn (object $r): array => [
                'rule_code' => (string) $r->rule_code,
                'severity' => (int) $r->severity,
                'status' => (int) $r->status,
                'period_start' => (string) $r->period_start,
                'period_end' => (string) $r->period_end,
                'metric' => (string) $r->metric,
                'threshold' => (string) $r->threshold,
            ])->values()->all());
    }

    public function excuses(int $schoolId, int $academicYearId, int $enrollmentId): array
    {
        return array_values(DB::table('attendance.excuses')
            ->where('school_id', $schoolId)->where('academic_year_id', $academicYearId)->where('enrollment_id', $enrollmentId)
            ->orderByDesc('date_from')->orderByDesc('id')
            ->limit(50)
            ->get(['date_from', 'date_to', 'excuse_type', 'status', 'reason'])
            ->map(static fn (object $r): array => [
                'date_from' => (string) $r->date_from,
                'date_to' => (string) $r->date_to,
                'excuse_type' => (int) $r->excuse_type,
                'status' => (int) $r->status,
                'reason' => (string) $r->reason,
            ])->values()->all());
    }

    public function guardians(int $studentId): array
    {
        return array_values(DB::table('guardians.student_guardians as sg')
            ->join('guardians.guardians as g', 'g.id', '=', 'sg.guardian_id')
            ->where('sg.student_id', $studentId)
            ->orderByDesc('sg.is_primary')->orderBy('g.full_name')
            ->get(['g.full_name', 'g.phone', 'g.email', 'g.occupation', 'sg.is_primary', 'sg.is_emergency_contact'])
            ->map(static fn (object $r): array => [
                'full_name' => (string) $r->full_name,
                'phone' => $r->phone === null ? null : (string) $r->phone,
                'email' => $r->email === null ? null : (string) $r->email,
                'occupation' => $r->occupation === null ? null : (string) $r->occupation,
                'is_primary' => (bool) $r->is_primary,
                'is_emergency_contact' => (bool) $r->is_emergency_contact,
            ])->values()->all());
    }

    /** The attendance reports' counting rule: a decided status, the lesson not cancelled, the sheet not rejected. */
    private function counted(int $schoolId, int $academicYearId, int $enrollmentId): Builder
    {
        return DB::table('attendance.records as r')
            ->join('attendance.sessions as s', 's.id', '=', 'r.session_id')
            ->where('r.school_id', $schoolId)->where('r.academic_year_id', $academicYearId)->where('r.enrollment_id', $enrollmentId)
            ->where('r.status', '>', 0)
            ->where('s.status', '<>', 3)
            ->where('s.sheet_status', '<>', 6);
    }
}
