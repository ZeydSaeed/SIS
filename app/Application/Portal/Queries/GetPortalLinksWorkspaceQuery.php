<?php

namespace App\Application\Portal\Queries;

use App\Application\Contracts\Query;
use App\Domain\Portal\ValueObjects\PortalKind;
use App\Domain\Portal\ValueObjects\PortalScope;

/**
 * «البوابات الأكاديمية» page of a school: its settings, the counts per portal, and (PD-040) the placement filters, the
 * restricted group (`scope`), the other filters (`code`, `signed`, `device`, `ready`) and one page of the list of
 * `listKind` holders under them.
 */
final readonly class GetPortalLinksWorkspaceQuery implements Query
{
    /** @param  array{code?: string, signed?: string, device?: string, ready?: string}  $filters */
    public function __construct(
        public int $schoolId,
        public ?PortalScope $scope = null,
        public array $filters = [],
        public PortalKind $listKind = PortalKind::Student,
        public int $page = 1,
        public int $perPage = 25,
    ) {}
}
