<?php

namespace App\Infrastructure\Persistence\Grading;

use App\Application\Grading\Contracts\GradingItemTypeStorePort;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class EloquentGradingItemTypeStore implements GradingItemTypeStorePort
{
    public function list(int $schoolId): array
    {
        return $this->table()->where('school_id', $schoolId)
            ->where(static fn ($q) => $q->where('status', 1)->orWhere('code', '<', 100))
            ->orderBy('category')->orderBy('code')
            ->get(['id', 'category', 'code', 'name', 'status'])
            ->map(static fn (object $r): array => ['id' => (int) $r->id, 'category' => (int) $r->category, 'code' => (int) $r->code, 'name' => (string) $r->name, 'status' => (int) $r->status])
            ->all();
    }

    public function findCode(int $schoolId, int $category, int $code): ?array
    {
        $r = $this->table()->where('school_id', $schoolId)->where('category', $category)->where('code', $code)->first(['id', 'category', 'code', 'name', 'status']);

        return $r === null ? null : ['id' => (int) $r->id, 'category' => (int) $r->category, 'code' => (int) $r->code, 'name' => (string) $r->name, 'status' => (int) $r->status];
    }

    public function insertWithStatus(int $schoolId, int $category, int $code, string $name, int $status, int $actorUserId): int
    {
        return (int) $this->table()->insertGetId([
            'school_id' => $schoolId, 'category' => $category, 'code' => $code, 'name' => $name, 'status' => $status,
            'created_by' => $actorUserId, 'updated_by' => $actorUserId,
        ]);
    }

    public function restore(int $schoolId, int $id, string $name, int $actorUserId): void
    {
        $this->table()->where('school_id', $schoolId)->where('id', $id)
            ->update(['name' => $name, 'status' => 1, 'updated_by' => $actorUserId, 'updated_at' => DB::raw('NOW()')]);
    }

    public function find(int $schoolId, int $id): ?array
    {
        $r = $this->table()->where('school_id', $schoolId)->where('id', $id)->where('status', 1)->first(['id', 'category', 'code', 'name']);

        return $r === null ? null : ['id' => (int) $r->id, 'category' => (int) $r->category, 'code' => (int) $r->code, 'name' => (string) $r->name];
    }

    public function nameTaken(int $schoolId, int $category, string $name, ?int $exceptId): bool
    {
        return $this->table()->where('school_id', $schoolId)->where('category', $category)->where('status', 1)
            ->whereRaw('lower(name) = lower(?)', [$name])
            ->when($exceptId !== null, static fn ($q) => $q->where('id', '<>', $exceptId))
            ->exists();
    }

    public function nextCode(int $schoolId, int $category): int
    {
        // One writer per school and category at a time (the unique code is the last guard).
        DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['grading.item_types:'.$schoolId.':'.$category]);
        $max = $this->table()->where('school_id', $schoolId)->where('category', $category)->max('code');

        return max(100, (int) $max + 1);
    }

    public function insert(int $schoolId, int $category, int $code, string $name, int $actorUserId): int
    {
        return (int) $this->table()->insertGetId([
            'school_id' => $schoolId,
            'category' => $category,
            'code' => $code,
            'name' => $name,
            'created_by' => $actorUserId,
            'updated_by' => $actorUserId,
        ]);
    }

    public function rename(int $schoolId, int $id, string $name, int $actorUserId): void
    {
        $this->table()->where('school_id', $schoolId)->where('id', $id)
            ->update(['name' => $name, 'updated_by' => $actorUserId, 'updated_at' => DB::raw('NOW()')]);
    }

    public function archive(int $schoolId, int $id, int $actorUserId): void
    {
        $this->table()->where('school_id', $schoolId)->where('id', $id)
            ->update(['status' => 2, 'updated_by' => $actorUserId, 'updated_at' => DB::raw('NOW()')]);
    }

    private function table(): Builder
    {
        return DB::table('grading.item_types');
    }
}
