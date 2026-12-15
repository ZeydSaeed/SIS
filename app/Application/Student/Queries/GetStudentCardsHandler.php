<?php

namespace App\Application\Student\Queries;

use App\Application\Contracts\Query;
use App\Application\Contracts\QueryHandler;
use App\Application\Student\Contracts\StudentCardReadInterface;

/**
 * «البطاقات التعريفية للطلاب» (owner's requests, 2026-12-15/16): one card per student placed for the year, filtered
 * and paginated on the server; the view's counts for the side rail.
 */
final class GetStudentCardsHandler implements QueryHandler
{
    public const MAX_PER_PAGE = 120;

    public function __construct(
        private readonly StudentCardReadInterface $cards,
    ) {}

    /**
     * @return array{items: list<array<string, mixed>>, total: int, counts: array<string, int>}
     */
    public function handle(Query $query): array
    {
        assert($query instanceof GetStudentCardsQuery);
        $view = in_array($query->view, GetStudentCardsQuery::VIEWS, true) ? $query->view : 'all';

        return $this->cards->cards(
            $query->schoolId,
            $query->academicYearId,
            $query->branchIds,
            $query->departmentIds,
            $query->classIds,
            $query->sectionIds,
            $view,
            mb_substr(trim($query->search), 0, 100),
            max(1, $query->page),
            max(1, min(self::MAX_PER_PAGE, $query->perPage)),
        );
    }
}
