<?php

namespace App\Infrastructure\Persistence\Portal;

use App\Application\Portal\Contracts\PortalSettingsStorePort;
use App\Domain\Portal\ValueObjects\PortalSettings;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * organization.page_settings, key `portals` — one row per school (PD-038). Until a row is saved, or while the table's
 * migration has not run, the defaults apply (students and teachers open, a year's remember-device, 5/min, 20/hour).
 */
final class PagePortalSettingsStore implements PortalSettingsStorePort
{
    public const KEY = 'portals';

    /** @var array<int, PortalSettings> */
    private array $memo = [];

    public function get(int $schoolId): PortalSettings
    {
        if (isset($this->memo[$schoolId])) {
            return $this->memo[$schoolId];
        }
        $read = static fn (): ?object => DB::table('organization.page_settings')->where('school_id', $schoolId)->where('key', self::KEY)->first(['settings']);
        try {
            $row = DB::transactionLevel() > 0 ? DB::transaction($read) : $read();
        } catch (QueryException $e) {
            if (($e->errorInfo[0] ?? null) !== '42P01') {
                throw $e;
            }
            $row = null;
        }

        return $this->memo[$schoolId] = $row === null
            ? PortalSettings::defaults()
            : PortalSettings::fromArray((array) json_decode((string) $row->settings, true));
    }

    public function put(int $schoolId, PortalSettings $settings, int $actorUserId): int
    {
        unset($this->memo[$schoolId]);
        $row = DB::selectOne(
            'INSERT INTO organization.page_settings (school_id, key, settings, updated_by) VALUES (?, ?, ?::jsonb, ?)
             ON CONFLICT (school_id, key) DO UPDATE SET settings = EXCLUDED.settings, version = organization.page_settings.version + 1,
                 updated_by = EXCLUDED.updated_by, updated_at = NOW()
             RETURNING version',
            [$schoolId, self::KEY, json_encode((object) $settings->toArray(), JSON_UNESCAPED_UNICODE), $actorUserId],
        );

        return (int) $row->version;
    }
}
