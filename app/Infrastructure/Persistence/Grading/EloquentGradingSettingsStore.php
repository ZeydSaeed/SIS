<?php

namespace App\Infrastructure\Persistence\Grading;

use App\Application\Grading\Contracts\GradingSettingsStorePort;
use Illuminate\Support\Facades\DB;

final class EloquentGradingSettingsStore implements GradingSettingsStorePort
{
    public function find(int $schoolId, int $academicYearId, string $key): ?array
    {
        $r = DB::table('grading.page_settings')->where('school_id', $schoolId)->where('academic_year_id', $academicYearId)->where('key', $key)->first(['settings', 'version']);

        return $r === null ? null : ['settings' => (array) json_decode((string) $r->settings, true), 'version' => (int) $r->version];
    }

    public function put(int $schoolId, int $academicYearId, string $key, array $settings, int $actorUserId): int
    {
        $json = json_encode((object) $settings, JSON_UNESCAPED_UNICODE);
        $row = DB::selectOne(
            'INSERT INTO grading.page_settings (school_id, academic_year_id, key, settings, updated_by) VALUES (?, ?, ?, ?::jsonb, ?)
             ON CONFLICT (school_id, academic_year_id, key) DO UPDATE SET settings = EXCLUDED.settings, version = grading.page_settings.version + 1,
                 updated_by = EXCLUDED.updated_by, updated_at = NOW()
             RETURNING version',
            [$schoolId, $academicYearId, $key, $json, $actorUserId],
        );

        return (int) $row->version;
    }
}
