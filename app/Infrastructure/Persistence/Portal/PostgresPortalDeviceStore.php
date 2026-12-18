<?php

namespace App\Infrastructure\Persistence\Portal;

use App\Application\Portal\Contracts\PortalDeviceStorePort;
use App\Domain\Portal\ValueObjects\PortalKind;
use Illuminate\Support\Facades\DB;

/**
 * security.portal_devices (migration 2026_12_18_200000): FORCE RLS on school_id; rows are revoked, never deleted.
 * Until the migration runs on a server the table is absent: nothing is remembered (sign-in by code still works) and
 * the counts are zero — a portal or the links page never fails for it.
 */
final class PostgresPortalDeviceStore implements PortalDeviceStorePort
{
    private ?bool $ready = null;

    public function isAvailable(): bool
    {
        return $this->ready ??= (bool) (DB::selectOne("SELECT to_regclass('security.portal_devices') IS NOT NULL AS present")->present ?? false);
    }

    public function create(int $schoolId, PortalKind $kind, int $holderId, int $codeId, string $selector, string $validatorHash, ?string $userAgent, \DateTimeImmutable $expiresAt): void
    {
        if (! $this->isAvailable()) {
            return;
        }
        DB::insert(
            'INSERT INTO security.portal_devices (school_id, holder_type, holder_id, id_code_id, selector, validator_hash, user_agent, expires_at, last_used_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())',
            [$schoolId, $kind->value, $holderId, $codeId, $selector, $validatorHash, $userAgent, $expiresAt->format(DATE_ATOM)],
        );
    }

    public function findOpen(int $schoolId, PortalKind $kind, string $selector): ?array
    {
        if (! $this->isAvailable()) {
            return null;
        }
        $r = DB::selectOne(
            'SELECT id, holder_id, id_code_id, validator_hash, expires_at FROM security.portal_devices
             WHERE selector = ? AND school_id = ? AND holder_type = ? AND revoked_at IS NULL',
            [$selector, $schoolId, $kind->value],
        );

        return $r === null ? null : [
            'id' => (int) $r->id,
            'holder_id' => (int) $r->holder_id,
            'id_code_id' => (int) $r->id_code_id,
            'validator_hash' => trim((string) $r->validator_hash),
            'expires_at' => (string) $r->expires_at,
        ];
    }

    public function rotate(int $schoolId, int $deviceId, string $validatorHash): void
    {
        DB::update(
            'UPDATE security.portal_devices SET validator_hash = ?, last_used_at = NOW() WHERE id = ? AND school_id = ? AND revoked_at IS NULL',
            [$validatorHash, $deviceId, $schoolId],
        );
    }

    public function revoke(int $schoolId, int $deviceId, int $reason): void
    {
        DB::update(
            'UPDATE security.portal_devices SET revoked_at = NOW(), revoke_reason = ? WHERE id = ? AND school_id = ? AND revoked_at IS NULL',
            [$reason, $deviceId, $schoolId],
        );
    }

    public function openCounts(int $schoolId): array
    {
        $out = ['student' => 0, 'teacher' => 0];
        if (! $this->isAvailable()) {
            return $out;
        }
        foreach (DB::select('SELECT holder_type, COUNT(*) AS n FROM security.portal_devices WHERE school_id = ? AND revoked_at IS NULL AND expires_at > NOW() GROUP BY holder_type', [$schoolId]) as $r) {
            $kind = PortalKind::tryFrom((int) $r->holder_type);
            if ($kind !== null) {
                $out[$kind->slug()] = (int) $r->n;
            }
        }

        return $out;
    }
}
