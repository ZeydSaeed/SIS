<?php

namespace App\Application\Results\Queries;

use App\Application\Results\Contracts\ResultsPageSettingsRepositoryInterface;
use App\Domain\Results\Services\ResultsPageSettingsRules;

/** The stored settings of one «النتائج» page (null = never saved: the page shows its defaults). */
final class GetResultsPageSettingsHandler
{
    public function __construct(private readonly ResultsPageSettingsRepositoryInterface $settings) {}

    /** @return array{settings: array<string, mixed>, version: int}|null */
    public function handle(GetResultsPageSettingsQuery $query): ?array
    {
        if (! in_array($query->page, ResultsPageSettingsRules::PAGES, true)) {
            return null;
        }
        $row = $this->settings->find($query->schoolId, $query->academicYearId, $query->page);

        return $row === null ? null : ['settings' => $row['settings'], 'version' => $row['version']];
    }
}
