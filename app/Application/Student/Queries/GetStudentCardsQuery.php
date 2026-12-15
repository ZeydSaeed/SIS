<?php

namespace App\Application\Student\Queries;

use App\Application\Contracts\Query;

final readonly class GetStudentCardsQuery implements Query
{
    public const VIEWS = ['all', 'male', 'female', 'with_code', 'without_code'];

    /**
     * @param  list<int>  $branchIds
     * @param  list<int>  $departmentIds
     * @param  list<int>  $classIds
     * @param  list<int>  $sectionIds
     */
    public function __construct(
        public int $schoolId,
        public int $academicYearId,
        public array $branchIds = [],
        public array $departmentIds = [],
        public array $classIds = [],
        public array $sectionIds = [],
        public string $view = 'all',
        public string $search = '',
        public int $page = 1,
        public int $perPage = 12,
    ) {}
}
