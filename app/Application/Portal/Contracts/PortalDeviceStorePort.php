<?php

namespace App\Application\Portal\Contracts;

use App\Domain\Portal\ValueObjects\PortalKind;

/** «تذكّر هذا الجهاز» rows (security.portal_devices): created, found by selector, rotated, revoked — never deleted. */
interface PortalDeviceStorePort
{
    public const REVOKE_SIGNED_OUT = 1;

    public const REVOKE_CODE_CHANGED = 2;

    public const REVOKE_EXPIRED = 3;

    public const REVOKE_TOKEN_MISMATCH = 4;

    public const REVOKE_FORGOTTEN = 5;

    /** False while the table's migration has not run on this server: nothing can be remembered. */
    public function isAvailable(): bool;

    public function create(int $schoolId, PortalKind $kind, int $holderId, int $codeId, string $selector, string $validatorHash, ?string $userAgent, \DateTimeImmutable $expiresAt): void;

    /**
     * An unrevoked device of this kind by its selector.
     *
     * @return array{id: int, holder_id: int, id_code_id: int, validator_hash: string, expires_at: string}|null
     */
    public function findOpen(int $schoolId, PortalKind $kind, string $selector): ?array;

    public function rotate(int $schoolId, int $deviceId, string $validatorHash): void;

    public function revoke(int $schoolId, int $deviceId, int $reason): void;

    /** The links page: remembered devices still open, per kind slug. @return array<string, int> */
    public function openCounts(int $schoolId): array;
}
