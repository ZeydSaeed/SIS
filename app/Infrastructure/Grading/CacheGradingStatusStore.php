<?php

namespace App\Infrastructure\Grading;

use App\Application\Grading\Contracts\GradingStatusStore;
use Illuminate\Support\Facades\Cache;

final class CacheGradingStatusStore implements GradingStatusStore
{
    public function putYearCalculation(int $schoolId, int $academicYearId, array $state): void
    {
        Cache::put(self::key($schoolId, $academicYearId), $state, now()->addDays(7));
    }

    public function yearCalculation(int $schoolId, int $academicYearId): ?array
    {
        $state = Cache::get(self::key($schoolId, $academicYearId));

        return is_array($state) ? $state : null;
    }

    private static function key(int $schoolId, int $academicYearId): string
    {
        return "grading.year-calculation.{$schoolId}.{$academicYearId}";
    }
}
