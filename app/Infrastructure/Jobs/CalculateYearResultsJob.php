<?php

namespace App\Infrastructure\Jobs;

use App\Application\Grading\Support\YearCalculationService;
use App\Security\Context\SchoolContextScope;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** «احتساب الكل» of «نظام الدرجات»: the year's decisions and subject results, inside the school's RLS context. */
final class CalculateYearResultsJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 1800;

    public function __construct(
        public readonly int $schoolId,
        public readonly int $academicYearId,
        public readonly int $userId,
    ) {}

    public function handle(SchoolContextScope $scope, YearCalculationService $service): void
    {
        $scope->run($this->schoolId, fn () => $service->run($this->schoolId, $this->academicYearId, $this->userId));
    }
}
