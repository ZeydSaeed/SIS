<?php

namespace App\Application\Academic\Results;

use App\Application\Shared\Results\ApplicationResult;

final readonly class SaveAcademicTermsResult extends ApplicationResult
{
    private function __construct(
        bool $success,
        public int $added = 0,
        public int $changed = 0,
        public int $stopped = 0,
        bool $fromIdempotencyCache = false,
    ) {
        parent::__construct($success, [], [], $fromIdempotencyCache);
    }

    public static function success(int $added, int $changed, int $stopped, bool $replayed = false): self
    {
        return new self(true, $added, $changed, $stopped, $replayed);
    }
}
