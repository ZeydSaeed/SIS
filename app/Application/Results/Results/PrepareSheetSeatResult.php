<?php

namespace App\Application\Results\Results;

use App\Application\Shared\Results\ApplicationResult;

/** The seat a directly entered mark goes on (PrepareSheetSeat). */
final readonly class PrepareSheetSeatResult extends ApplicationResult
{
    private function __construct(
        bool $success,
        public ?int $examEnrollmentId = null,
        public ?int $examId = null,
        array $errors = [],
        array $warnings = [],
        bool $fromIdempotencyCache = false,
    ) {
        parent::__construct($success, $errors, $warnings, $fromIdempotencyCache);
    }

    public static function success(int $examEnrollmentId, int $examId): self
    {
        return new self(true, $examEnrollmentId, $examId);
    }
}
