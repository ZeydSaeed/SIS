<?php

namespace App\Application\Grading\Contracts;

/**
 * DEC-088 (the committee desk): whether the acting account belongs to the CHAIR (role 1) of an active committee of
 * the year, with a membership in force today — read from grading.committee_members each time, never from a role held
 * by the account. Only an explicit «as the committee's chair» step asks (the portal's committee desk).
 */
interface CommitteeChairPort
{
    public function isActiveChair(int $schoolId, int $academicYearId, int $actorUserId): bool;
}
