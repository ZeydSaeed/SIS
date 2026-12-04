<?php

namespace App\Infrastructure\Persistence\Grading;

use App\Application\Grading\Contracts\SchemeTemplateStorePort;
use App\Database\SchemaHelper;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class EloquentSchemeTemplateStore implements SchemeTemplateStorePort
{
    public function list(int $schoolId): array
    {
        return $this->table()->where('school_id', $schoolId)->where('status', 1)->orderBy('name')
            ->get(['id', 'name', 'description', 'version', 'tree', 'updated_at'])
            ->map(static function (object $r): array {
                $tree = (array) json_decode((string) $r->tree, true);
                $nodes = 0;
                $periods = 0;
                $walk = static function (array $list) use (&$walk, &$nodes, &$periods): void {
                    foreach ($list as $n) {
                        $nodes++;
                        if ((int) ($n['kind'] ?? 0) === 2) {
                            $periods++;
                        }
                        $walk((array) ($n['children'] ?? []));
                    }
                };
                $walk($tree);

                return ['id' => (int) $r->id, 'name' => (string) $r->name, 'description' => $r->description, 'version' => (int) $r->version,
                    'nodes' => $nodes, 'periods' => $periods, 'updated_at' => (string) $r->updated_at];
            })->all();
    }

    public function find(int $schoolId, int $id): ?array
    {
        $r = $this->table()->where('school_id', $schoolId)->where('id', $id)->where('status', 1)
            ->first(['id', 'name', 'description', 'tree', 'settings', 'version']);

        return $r === null ? null : [
            'id' => (int) $r->id,
            'name' => (string) $r->name,
            'description' => $r->description,
            'tree' => (array) json_decode((string) $r->tree, true),
            'settings' => (array) json_decode((string) $r->settings, true),
            'version' => (int) $r->version,
        ];
    }

    public function nameTaken(int $schoolId, string $name, ?int $exceptId): bool
    {
        return $this->table()->where('school_id', $schoolId)->where('status', 1)
            ->whereRaw('lower(name) = lower(?)', [$name])
            ->when($exceptId !== null, static fn ($q) => $q->where('id', '<>', $exceptId))
            ->exists();
    }

    public function insert(int $schoolId, string $name, ?string $description, array $tree, array $settings, ?int $sourcePlanId, int $actorUserId): int
    {
        return (int) $this->table()->insertGetId([
            'school_id' => $schoolId,
            'name' => $name,
            'description' => $description,
            'tree' => json_encode($tree, JSON_UNESCAPED_UNICODE),
            'settings' => json_encode((object) $settings, JSON_UNESCAPED_UNICODE),
            'source_plan_id' => $sourcePlanId,
            'created_by' => $actorUserId,
            'updated_by' => $actorUserId,
        ]);
    }

    public function update(int $id, string $name, ?string $description, ?array $tree, ?array $settings, ?int $sourcePlanId, int $actorUserId): void
    {
        $set = ['name' => $name, 'description' => $description, 'updated_by' => $actorUserId, 'updated_at' => DB::raw('NOW()'), 'version' => DB::raw('version + 1')];
        if ($tree !== null) {
            $set['tree'] = json_encode($tree, JSON_UNESCAPED_UNICODE);
            $set['settings'] = json_encode((object) ($settings ?? []), JSON_UNESCAPED_UNICODE);
            $set['source_plan_id'] = $sourcePlanId;
        }
        $this->table()->where('id', $id)->update($set);
    }

    public function archive(int $schoolId, array $ids, int $actorUserId): int
    {
        if ($ids === []) {
            return 0;
        }

        return $this->table()->where('school_id', $schoolId)->whereIn('id', $ids)->where('status', 1)
            ->update(['status' => 2, 'updated_by' => $actorUserId, 'updated_at' => DB::raw('NOW()')]);
    }

    private function table(): Builder
    {
        return DB::table(SchemaHelper::qualified('grading', 'scheme_templates'));
    }
}
