<?php

namespace App\Application\Users\Results;

use App\Application\Shared\Results\ApplicationResult;

/** The outcome of a «المستخدمون» write: the ids it touched and, for a new password, the password shown once. */
abstract readonly class UsersResult extends ApplicationResult
{
    /**
     * @param  list<int>  $ids
     * @param  list<string>  $errors
     * @param  list<array{name: string, username: string, password: string}>  $secrets
     */
    final protected function __construct(
        bool $success,
        public array $ids = [],
        array $errors = [],
        bool $fromIdempotencyCache = false,
        public array $secrets = [],
        public int $count = 0,
    ) {
        parent::__construct($success, $errors, [], $fromIdempotencyCache);
    }

    /**
     * @param  list<int>  $ids
     * @param  list<array{name: string, username: string, password: string}>  $secrets
     */
    public static function success(array $ids, array $secrets = [], bool $fromIdempotencyCache = false, ?int $count = null): static
    {
        return new static(true, $ids, [], $fromIdempotencyCache, $secrets, $count ?? count($ids));
    }

    /** A repeated request (same idempotency key): the ids of the first run, nothing written again. */
    public static function replayed(mixed $ids): static
    {
        return new static(true, array_values(array_map('intval', is_array($ids) ? $ids : [])), [], true);
    }

    public static function failure(string $code): static
    {
        return new static(false, [], [$code]);
    }
}
