<?php

namespace App\Application\Portal\Results;

use App\Application\Shared\Results\ApplicationResult;

/** The saved settings row's version, or why nothing was saved. */
final readonly class SavePortalSettingsResult extends ApplicationResult
{
    private function __construct(bool $success, public int $version = 0, array $errors = [], bool $fromIdempotencyCache = false)
    {
        parent::__construct($success, $errors, [], $fromIdempotencyCache);
    }

    public static function success(int $version, bool $replayed = false): self
    {
        return new self(true, $version, fromIdempotencyCache: $replayed);
    }

    public static function failure(string $error): self
    {
        return new self(false, errors: [$error]);
    }
}
