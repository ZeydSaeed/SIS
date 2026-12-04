<?php

namespace App\Infrastructure\Grading;

use App\Application\Grading\Contracts\GradingJobDispatcher;
use App\Infrastructure\Jobs\CalculateYearResultsJob;

final class QueuedGradingJobs implements GradingJobDispatcher
{
    public function calculateYear(int $schoolId, int $academicYearId, int $actorUserId): void
    {
        CalculateYearResultsJob::dispatch($schoolId, $academicYearId, $actorUserId)->afterCommit();
    }
}
