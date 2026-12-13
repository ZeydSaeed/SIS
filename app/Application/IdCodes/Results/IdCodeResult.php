<?php

namespace App\Application\IdCodes\Results;

use App\Application\Shared\Results\ApplicationResult;

/**
 * «الأرقام التعريفية» write outcome (one subclass per command): how many holders were changed, whether the work was
 * handed to the queue, the new code when one holder got one, and the id of a saved row.
 */
abstract readonly class IdCodeResult extends ApplicationResult
{
    final protected function __construct(
        bool $success,
        public int $count = 0,
        public bool $queued = false,
        public ?string $code = null,
        public ?int $id = null,
        array $errors = [],
        bool $fromIdempotencyCache = false,
    ) {
        parent::__construct($success, $errors, [], $fromIdempotencyCache);
    }

    public static function success(int $count = 0, ?string $code = null, ?int $id = null): static
    {
        return new static(true, $count, false, $code, $id);
    }

    public static function queued(int $count): static
    {
        return new static(true, $count, true);
    }

    /** @param  array<string, mixed>  $cached */
    public static function fromIdempotency(array $cached): static
    {
        return new static(
            true,
            (int) ($cached['count'] ?? 0),
            (bool) ($cached['queued'] ?? false),
            isset($cached['code']) ? (string) $cached['code'] : null,
            isset($cached['id']) ? (int) $cached['id'] : null,
            fromIdempotencyCache: true,
        );
    }

    public static function failure(string $error): static
    {
        return new static(false, errors: [$error]);
    }

    /** @return array<string, mixed> */
    public function toCache(): array
    {
        return ['count' => $this->count, 'queued' => $this->queued, 'code' => $this->code, 'id' => $this->id];
    }
}
