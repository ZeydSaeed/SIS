<?php

namespace App\Application\Portal\Results;

use App\Application\Shared\Results\ApplicationResult;

/**
 * A portal opened (by the code, or by a remembered device) or refused — one subclass per command. On success: the holder and the code that opened
 * the page, and — when this browser is (still) remembered — the new cookie value and its lifetime in days.
 */
abstract readonly class PortalAccessResult extends ApplicationResult
{
    final protected function __construct(
        bool $success,
        public ?int $holderId = null,
        public ?int $codeId = null,
        public ?string $deviceCookie = null,
        public int $rememberDays = 0,
        array $errors = [],
    ) {
        parent::__construct($success, $errors);
    }

    public static function opened(int $holderId, int $codeId, ?string $deviceCookie = null, int $rememberDays = 0): static
    {
        return new static(true, $holderId, $codeId, $deviceCookie, $rememberDays);
    }

    public static function refused(string $error): static
    {
        return new static(false, errors: [$error]);
    }

    public function error(): ?string
    {
        return $this->errors[0] ?? null;
    }
}
