<?php

namespace App\Domain\Portal\Services;

/**
 * «تذكّر هذا الجهاز» token (PD-038, the split-token pattern of cyber_security): `selector.validator`. The selector
 * finds the row; only a SHA-256 of the validator is stored and compared in constant time, so a read of the table
 * cannot be replayed as a cookie.
 */
final readonly class PortalDeviceToken
{
    private function __construct(
        public string $selector,
        public string $validator,
    ) {}

    public static function issue(): self
    {
        return new self(bin2hex(random_bytes(12)), bin2hex(random_bytes(20)));
    }

    /** Parses the cookie value; null for anything that is not a token. */
    public static function parse(?string $value): ?self
    {
        if ($value === null || preg_match('/^([a-f0-9]{24})\.([a-f0-9]{40})$/', $value, $m) !== 1) {
            return null;
        }

        return new self($m[1], $m[2]);
    }

    public function withNewValidator(): self
    {
        return new self($this->selector, bin2hex(random_bytes(20)));
    }

    public function cookieValue(): string
    {
        return $this->selector.'.'.$this->validator;
    }

    public function validatorHash(): string
    {
        return hash('sha256', $this->validator);
    }

    public function matches(string $storedHash): bool
    {
        return hash_equals($storedHash, $this->validatorHash());
    }
}
