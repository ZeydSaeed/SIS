<?php

namespace App\Application\Portal\Queries;

use App\Application\Contracts\Query;
use App\Application\Contracts\QueryHandler;
use App\Application\Portal\Contracts\PortalDirectoryPort;

/**
 * What a portal page shows its holder (PD-038): name, code and the current year's placement — nothing sensitive
 * (no phone, address or national id), since the code alone opens the page.
 *
 * @implements QueryHandler<GetPortalHolderProfileQuery, array<string, mixed>|null>
 */
final class GetPortalHolderProfileHandler implements QueryHandler
{
    public function __construct(private readonly PortalDirectoryPort $directory) {}

    /** @return array{name: string, code: string, school: string, year: ?string, lines: list<array{label: string, value: string}>}|null */
    public function handle(Query $query): ?array
    {
        assert($query instanceof GetPortalHolderProfileQuery);

        return $this->directory->profile($query->schoolId, $query->kind, $query->holderId);
    }
}
