<?php

namespace App\Infrastructure\Persistence\Academic;

use App\Database\SchemaHelper;
use App\Domain\Academic\Data\YearEventSnapshot;
use App\Domain\Academic\Repositories\YearEventRepositoryInterface;
use Illuminate\Support\Facades\DB;

final class EloquentYearEventRepository implements YearEventRepositoryInterface
{
    public function listForYear(int $academicYearId): array
    {
        return DB::table($this->table())
            ->where('academic_year_id', $academicYearId)
            ->orderBy('start_date')
            ->orderBy('id')
            ->get(['id', 'academic_year_id', 'event_type', 'name', 'start_date', 'end_date'])
            ->map(static fn (object $row): YearEventSnapshot => new YearEventSnapshot(
                id: (int) $row->id,
                academicYearId: (int) $row->academic_year_id,
                eventType: (int) $row->event_type,
                name: (string) $row->name,
                startDate: substr((string) $row->start_date, 0, 10),
                endDate: substr((string) $row->end_date, 0, 10),
            ))
            ->all();
    }

    public function insert(int $academicYearId, int $eventType, string $name, string $startDate, string $endDate): int
    {
        return (int) DB::table($this->table())->insertGetId([
            'academic_year_id' => $academicYearId,
            'event_type' => $eventType,
            'name' => $name,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function update(int $id, int $eventType, string $name, string $startDate, string $endDate): void
    {
        DB::table($this->table())->where('id', $id)->update([
            'event_type' => $eventType,
            'name' => $name,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'updated_at' => now(),
        ]);
    }

    public function delete(int $id): void
    {
        DB::table($this->table())->where('id', $id)->delete();
    }

    private function table(): string
    {
        return SchemaHelper::qualified('academic', 'year_events');
    }
}
