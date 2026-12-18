<?php

namespace App\Infrastructure\Committee;

use App\Application\Grading\Contracts\CommitteeChairPort;
use Illuminate\Support\Facades\DB;

/** grading.committee_members (FORCE RLS on school_id): the actor's teacher is the chair of an active committee today. */
final class DbCommitteeChairGate implements CommitteeChairPort
{
    public function isActiveChair(int $schoolId, int $academicYearId, int $actorUserId): bool
    {
        return DB::selectOne('
            SELECT 1 AS ok FROM grading.committee_members m
            JOIN grading.committees c ON c.id = m.committee_id AND c.school_id = m.school_id
            JOIN teachers.teachers t ON t.id = m.teacher_id AND t.status = 1
            WHERE m.school_id = ? AND c.academic_year_id = ? AND c.status = 1 AND m.role = 1 AND t.user_id = ?
              AND m.effective_from <= CURRENT_DATE AND (m.effective_to IS NULL OR m.effective_to >= CURRENT_DATE)
            LIMIT 1', [$schoolId, $academicYearId, $actorUserId]) !== null;
    }
}
