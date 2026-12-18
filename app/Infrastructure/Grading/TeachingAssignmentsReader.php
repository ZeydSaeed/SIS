<?php

namespace App\Infrastructure\Grading;

use App\Application\Attendance\Contracts\TeacherDirectoryInterface;
use App\Application\Grading\Contracts\TeachingAssignmentsPort;
use App\Database\SchemaHelper;
use App\Domain\Grading\Data\TeacherAssignment;
use App\Domain\Teachers\ValueObjects\TeachingAssignmentStatus;
use Illuminate\Support\Facades\DB;

/** The user's teaching assignments active today (teachers.teaching_assignments; never a copy). */
final class TeachingAssignmentsReader implements TeachingAssignmentsPort
{
    public function __construct(private readonly TeacherDirectoryInterface $teachers) {}

    public function of(int $userId, int $schoolId, int $academicYearId): array
    {
        $teacherId = $this->teachers->teacherIdForUser($userId, $schoolId, $academicYearId);
        if ($teacherId === null) {
            return [];
        }
        $today = now()->toDateString();
        $int = static fn (mixed $v): ?int => $v === null ? null : (int) $v;

        return DB::table(SchemaHelper::qualified('teachers', 'teaching_assignments'))
            ->where('teacher_id', $teacherId)
            ->where('school_id', $schoolId)
            ->where('academic_year_id', $academicYearId)
            ->where('status', TeachingAssignmentStatus::Active)
            ->where('effective_from', '<=', $today)
            ->where(static fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', $today))
            ->orderBy('id')
            ->get(['id', 'subject_id', 'branch_id', 'department_id', 'class_id', 'section_id', 'subject_type'])
            ->map(static fn (object $r): TeacherAssignment => new TeacherAssignment(
                (int) $r->subject_id, (int) $r->branch_id, $int($r->department_id), $int($r->class_id), $int($r->section_id), $int($r->subject_type),
                (int) $r->id, $teacherId,
            ))
            ->all();
    }
}
