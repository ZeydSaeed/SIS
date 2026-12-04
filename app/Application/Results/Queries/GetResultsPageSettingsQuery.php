<?php

namespace App\Application\Results\Queries;

final readonly class GetResultsPageSettingsQuery
{
    public function __construct(
        public int $schoolId,
        public int $academicYearId,
        public string $page,
    ) {}
}
