<?php

namespace App\Application\Academic\Queries;

use App\Application\Academic\Contracts\AcademicYearReadRepositoryInterface;
use App\Application\Contracts\Query;
use App\Application\Contracts\QueryHandler;
use App\Domain\Academic\Services\AcademicYearCopy;
use App\Domain\Academic\ValueObjects\AcademicYearStatus;

final class GetAcademicYearCopyHandler implements QueryHandler
{
    public function __construct(private readonly AcademicYearReadRepositoryInterface $reads) {}

    /** @return array<string, mixed>|null the draft calendar (no ids), or null when the year does not exist */
    public function handle(Query $query): ?array
    {
        assert($query instanceof GetAcademicYearCopyQuery);
        $source = $this->reads->calendar($query->academicYearId);
        if ($source === null) {
            return null;
        }
        $shift = static fn (array $row): array => ['id' => null, 'start_date' => AcademicYearCopy::shiftDate($row['start_date']), 'end_date' => AcademicYearCopy::shiftDate($row['end_date'])] + $row;

        return [
            'year' => [
                'id' => null,
                'code' => AcademicYearCopy::shiftText($source['year']['code']),
                'name' => AcademicYearCopy::shiftText($source['year']['name']),
                'start_date' => AcademicYearCopy::shiftDate($source['year']['start_date']),
                'end_date' => AcademicYearCopy::shiftDate($source['year']['end_date']),
                'is_current' => false,
                'status' => AcademicYearStatus::Draft->value,
                'abbreviation' => $source['year']['abbreviation'],
                'color_hue' => $source['year']['color_hue'],
            ],
            'terms' => array_map($shift, $source['terms']),
            'breaks' => array_map($shift, $source['breaks']),
            'events' => array_map($shift, $source['events']),
        ];
    }
}
