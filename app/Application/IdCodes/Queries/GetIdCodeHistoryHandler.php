<?php

namespace App\Application\IdCodes\Queries;

use App\Application\Contracts\Query;
use App\Application\Contracts\QueryHandler;
use App\Application\IdCodes\Contracts\IdCodeReadRepositoryInterface;

final class GetIdCodeHistoryHandler implements QueryHandler
{
    public function __construct(
        private readonly IdCodeReadRepositoryInterface $reads,
    ) {}

    /** @return list<array<string, mixed>> */
    public function handle(Query $query): array
    {
        assert($query instanceof GetIdCodeHistoryQuery);

        return $this->reads->history($query->schoolId, $query->kind, $query->holderId);
    }
}
