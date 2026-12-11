<?php

namespace App\Application\Committee\Results;

use App\Application\Shared\Results\ApplicationResult;

/** The outcome of an «اللجنة الامتحانية» write: the ids it touched and how many rows changed. */
abstract readonly class CommitteeResult extends ApplicationResult
{
    /**
     * @param  list<int>  $ids
     * @param  list<string>  $errors
     */
    final protected function __construct(bool $success, public array $ids = [], array $errors = [], bool $fromIdempotencyCache = false, public int $count = 0)
    {
        parent::__construct($success, $errors, [], $fromIdempotencyCache);
    }

    /** @param  list<int>  $ids */
    public static function success(array $ids, ?int $count = null, bool $fromIdempotencyCache = false): static
    {
        return new static(true, $ids, [], $fromIdempotencyCache, $count ?? count($ids));
    }

    public static function replayed(mixed $payload): static
    {
        $ids = is_array($payload) && is_array($payload['ids'] ?? null) ? array_values(array_map('intval', $payload['ids'])) : [];

        return new static(true, $ids, [], true, is_array($payload) ? (int) ($payload['count'] ?? count($ids)) : 0);
    }

    public static function failure(string $code): static
    {
        return new static(false, [], [$code]);
    }
}
