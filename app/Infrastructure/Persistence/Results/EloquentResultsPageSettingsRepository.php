<?php

namespace App\Infrastructure\Persistence\Results;

use App\Application\Results\Contracts\ResultsPageSettingsRepositoryInterface;
use App\Database\SchemaHelper;
use Illuminate\Support\Facades\DB;

final class EloquentResultsPageSettingsRepository implements ResultsPageSettingsRepositoryInterface
{
    public function find(int $schoolId, int $academicYearId, string $page, bool $lock = false): ?array
    {
        $q = DB::table(SchemaHelper::qualified('results', 'page_settings'))
            ->where('school_id', $schoolId)->where('academic_year_id', $academicYearId)->where('page', $page);
        $row = ($lock ? $q->lockForUpdate() : $q)->first(['id', 'settings', 'version']);

        return $row === null ? null : [
            'id' => (int) $row->id,
            'settings' => (array) json_decode((string) $row->settings, true),
            'version' => (int) $row->version,
        ];
    }

    public function insert(int $schoolId, int $academicYearId, string $page, array $settings, int $actorUserId): int
    {
        return (int) DB::table(SchemaHelper::qualified('results', 'page_settings'))->insertGetId([
            'school_id' => $schoolId,
            'academic_year_id' => $academicYearId,
            'page' => $page,
            'settings' => json_encode((object) $settings, JSON_UNESCAPED_UNICODE),
            'updated_by' => $actorUserId,
        ]);
    }

    public function update(int $id, array $settings, int $version, int $actorUserId): void
    {
        DB::table(SchemaHelper::qualified('results', 'page_settings'))->where('id', $id)->update([
            'settings' => json_encode((object) $settings, JSON_UNESCAPED_UNICODE),
            'version' => $version,
            'updated_by' => $actorUserId,
            'updated_at' => DB::raw('NOW()'),
        ]);
    }

    public function addEvent(int $settingId, int $schoolId, string $page, int $version, array $settings, int $actorUserId): void
    {
        DB::table(SchemaHelper::qualified('results', 'page_setting_events'))->insert([
            'setting_id' => $settingId,
            'school_id' => $schoolId,
            'page' => $page,
            'version' => $version,
            'settings' => json_encode((object) $settings, JSON_UNESCAPED_UNICODE),
            'actor_id' => $actorUserId,
        ]);
    }

    public function savedAt(int $schoolId, int $academicYearId): array
    {
        return DB::table(SchemaHelper::qualified('results', 'page_settings'))
            ->where('school_id', $schoolId)->where('academic_year_id', $academicYearId)
            ->pluck('updated_at', 'page')->map(static fn (mixed $v): string => (string) $v)->all();
    }
}
