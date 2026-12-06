<?php

namespace App\Application\Grading\Queries;

use App\Application\Grading\Contracts\GradingPublicationStorePort;

/**
 * «نشر النتائج للطلاب» page (DEC-077, phase 4): each section with what keeps it from publishing, the periods that can
 * be published besides the final result, and the year's grading publications (active and withdrawn).
 */
final class GetGradingPublicationsHandler
{
    public function __construct(private readonly GradingPublicationStorePort $store) {}

    /** @return array{sections: list<array<string, mixed>>, periods: list<array{id: int, title: string, plan: string}>, publications: list<array<string, mixed>>} */
    public function handle(int $schoolId, int $academicYearId): array
    {
        $sections = array_map(static fn (array $s): array => $s + [
            'ready' => $s['students'] > 0 && $s['unfinished'] === 0 && $s['without_results'] === 0 && $s['stale'] === 0,
        ], $this->store->readiness($schoolId, $academicYearId));

        return [
            'sections' => $sections,
            'periods' => $this->store->periods($schoolId, $academicYearId),
            'publications' => $this->store->publications($schoolId, $academicYearId),
        ];
    }
}
