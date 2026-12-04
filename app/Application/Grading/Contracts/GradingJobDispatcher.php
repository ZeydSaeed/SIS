<?php

namespace App\Application\Grading\Contracts;

/** Heavy «نظام الدرجات» work runs on the queue (never in the HTTP request). */
interface GradingJobDispatcher
{
    public function calculateYear(int $schoolId, int $academicYearId, int $actorUserId): void;
}
