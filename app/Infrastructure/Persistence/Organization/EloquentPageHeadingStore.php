<?php

namespace App\Infrastructure\Persistence\Organization;

use App\Application\Organization\Contracts\PageHeadingStorePort;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/** organization.page_settings, key `page_heading` — one indexed row per school, read once per request (scoped binding). */
final class EloquentPageHeadingStore implements PageHeadingStorePort
{
    public const KEY = 'page_heading';

    /** @var array<int, array{settings: array<string, mixed>, version: int}|null> */
    private array $memo = [];

    public function find(int $schoolId): ?array
    {
        if (array_key_exists($schoolId, $this->memo)) {
            return $this->memo[$schoolId];
        }
        $read = static fn (): ?object => DB::table('organization.page_settings')->where('school_id', $schoolId)->where('key', self::KEY)->first(['settings', 'version']);
        try {
            // Inside an open transaction the read gets a savepoint, so a missing table cannot abort the caller's work.
            $r = DB::transactionLevel() > 0 ? DB::transaction($read) : $read();
        } catch (QueryException $e) {
            // The table comes with migration 2026_12_18_120000: until it runs, every page shows the default heading
            // (a shared prop must never break every page). Any other database error is not hidden.
            if (($e->errorInfo[0] ?? null) !== '42P01') {
                throw $e;
            }
            $r = null;
        }

        return $this->memo[$schoolId] = $r === null ? null : ['settings' => (array) json_decode((string) $r->settings, true), 'version' => (int) $r->version];
    }

    public function put(int $schoolId, array $settings, int $actorUserId): int
    {
        unset($this->memo[$schoolId]);
        $row = DB::selectOne(
            'INSERT INTO organization.page_settings (school_id, key, settings, updated_by) VALUES (?, ?, ?::jsonb, ?)
             ON CONFLICT (school_id, key) DO UPDATE SET settings = EXCLUDED.settings, version = organization.page_settings.version + 1,
                 updated_by = EXCLUDED.updated_by, updated_at = NOW()
             RETURNING version',
            [$schoolId, self::KEY, json_encode((object) $settings, JSON_UNESCAPED_UNICODE), $actorUserId],
        );

        return (int) $row->version;
    }
}
