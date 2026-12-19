<?php

namespace App\Application\Curriculum\Results;

use App\Application\Shared\Results\ApplicationResult;

final readonly class ReactivateCurriculumSubjectResult extends ApplicationResult
{
    private function __construct(
        bool $success,
        public ?int $linkId = null,
        array $errors = [],
        bool $fromIdempotencyCache = false,
        /** The curriculum of the line (its students get the subject again); null on an idempotent replay. */
        public ?int $curriculumId = null,
    ) {
        parent::__construct($success, $errors, [], $fromIdempotencyCache);
    }

    public static function success(int $linkId, ?int $curriculumId = null): self
    {
        return new self(true, $linkId, curriculumId: $curriculumId);
    }

    public static function fromIdempotency(int $linkId): self
    {
        return new self(true, $linkId, fromIdempotencyCache: true);
    }

    /** @param  list<string>  $errors */
    public static function failure(array $errors): self
    {
        return new self(false, null, $errors);
    }
}
