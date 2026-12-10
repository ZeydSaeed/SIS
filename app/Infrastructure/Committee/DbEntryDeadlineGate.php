<?php

namespace App\Infrastructure\Committee;

use App\Application\Grading\Contracts\EntryDeadlinePort;
use App\Database\SchemaHelper;
use Illuminate\Support\Facades\DB;

/**
 * The active committee deadlines that cover a sheet (each scope field empty = every one), with the latest active
 * extension of the actor's teacher record. One query per save; the partial index on active deadlines serves it.
 */
final class DbEntryDeadlineGate implements EntryDeadlinePort
{
    private static ?bool $ready = null;

    public function covering(int $schoolId, int $academicYearId, int $sectionId, int $classId, int $subjectId, int $itemId, int $actorUserId): array
    {
        $table = SchemaHelper::qualified('grading', 'entry_deadlines');
        // A database without the committee migration has no deadlines.
        self::$ready ??= DB::getSchemaBuilder()->hasTable($table);
        if (! self::$ready) {
            return [];
        }
        $teacherId = DB::table(SchemaHelper::qualified('teachers', 'teachers'))->where('user_id', $actorUserId)->value('id');
        $scope = static fn ($q, string $column, int $value) => $q->where(static fn ($w) => $w->whereNull($column)->orWhere($column, $value));

        return DB::table($table.' as d')
            ->where('d.school_id', $schoolId)
            ->where('d.academic_year_id', $academicYearId)
            ->where('d.status', 1)
            ->tap(static fn ($q) => $scope($q, 'd.item_id', $itemId))
            ->tap(static fn ($q) => $scope($q, 'd.subject_id', $subjectId))
            ->tap(static fn ($q) => $scope($q, 'd.class_id', $classId))
            ->tap(static fn ($q) => $scope($q, 'd.section_id', $sectionId))
            ->select(['d.opens_at', 'd.closes_at'])
            ->selectSub(
                DB::table(SchemaHelper::qualified('grading', 'deadline_extensions').' as e')
                    ->whereColumn('e.deadline_id', 'd.id')
                    ->where('e.status', 1)
                    ->where('e.teacher_id', $teacherId === null ? 0 : (int) $teacherId)
                    ->selectRaw('MAX(e.until)'),
                'extended_until',
            )
            ->get()
            ->map(static fn (object $d): array => [
                'opens_at' => $d->opens_at === null ? null : new \DateTimeImmutable((string) $d->opens_at),
                'closes_at' => new \DateTimeImmutable((string) $d->closes_at),
                'extended_until' => $d->extended_until === null ? null : new \DateTimeImmutable((string) $d->extended_until),
            ])

            ->pipe(static fn ($c): array => array_values($c->all()));
    }
}
