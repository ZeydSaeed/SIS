<?php

namespace App\Application\Grading\Results;

use App\Application\Shared\Results\ApplicationResult;

/**
 * Outcome of a «نظام الدرجات» command: the command's payload (sheet, counts, row errors …). Each command has its own
 * subclass (ARCH-202); the shape is shared because every write goes through GradingCommandRunner.
 */
abstract readonly class GradingResult extends ApplicationResult
{
    /** @param  array<string, mixed>  $data */
    final public function __construct(
        bool $success,
        public array $data = [],
        array $errors = [],
        array $warnings = [],
        bool $fromIdempotencyCache = false,
    ) {
        parent::__construct($success, $errors, $warnings, $fromIdempotencyCache);
    }

    /** @param  array<string, mixed>  $payload */
    public static function fromPayload(array $payload): static
    {
        return new static(true, $payload, [], [], (bool) ($payload['replayed'] ?? false));
    }
}
