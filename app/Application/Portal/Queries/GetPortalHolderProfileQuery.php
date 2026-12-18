<?php

namespace App\Application\Portal\Queries;

use App\Application\Contracts\Query;
use App\Domain\Portal\ValueObjects\PortalKind;

/** The portal page of the holder its session opened (the id comes from the session, never from the request). */
final readonly class GetPortalHolderProfileQuery implements Query
{
    public function __construct(
        public int $schoolId,
        public PortalKind $kind,
        public int $holderId,
    ) {}
}
