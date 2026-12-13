<?php

namespace App\Application\IdCodes\Queries;

use App\Application\Contracts\Query;

/**
 * «الأرقام التعريفية» page: one tab (students / teachers / duties) — the categories, one page of holders filtered by
 * code state (`current`, `expired`, `legacy` = a code made before the present rules, `none`, `ended`) and a search.
 */
final readonly class GetIdCodesWorkspaceQuery implements Query
{
    public const STATES = ['all', 'current', 'expired', 'legacy', 'none', 'ended'];

    public function __construct(
        public int $schoolId,
        public int $kind,
        public string $state,
        public string $search,
        public int $page,
        public int $perPage,
        public string $today,
    ) {}
}
