<?php

namespace App\Infrastructure\Persistence\Academic;

use App\Application\Academic\Contracts\AcademicYearReadRepositoryInterface;
use Illuminate\Support\Facades\DB;

final class AcademicYearReadRepository implements AcademicYearReadRepositoryInterface
{
    public function overview(): array
    {
        $rows = DB::select('
            SELECT y.id, y.code, y.name, y.start_date, y.end_date, y.is_current, y.status, y.abbreviation, y.color_hue,
                   (SELECT COUNT(*) FROM academic.terms t WHERE t.academic_year_id = y.id AND t.status = 1) AS terms_count,
                   (SELECT COUNT(*) FROM academic.holidays h WHERE h.academic_year_id = y.id AND h.school_id IS NULL AND h.status = 1) AS breaks_count,
                   (SELECT COUNT(*) FROM academic.year_events e WHERE e.academic_year_id = y.id) AS events_count
            FROM academic.academic_years y
            ORDER BY y.start_date DESC, y.id DESC
        ');

        return array_map(fn (object $r): array => $this->year($r) + [
            'terms_count' => (int) $r->terms_count,
            'breaks_count' => (int) $r->breaks_count,
            'events_count' => (int) $r->events_count,
        ], $rows);
    }

    public function calendar(int $academicYearId): ?array
    {
        $year = DB::table('academic.academic_years')
            ->where('id', $academicYearId)
            ->first(['id', 'code', 'name', 'start_date', 'end_date', 'is_current', 'status', 'abbreviation', 'color_hue']);
        if ($year === null) {
            return null;
        }

        $terms = DB::table('academic.terms')
            ->where('academic_year_id', $academicYearId)
            ->where('status', 1)
            ->orderBy('term_order')
            ->get(['id', 'code', 'name', 'term_order', 'start_date', 'end_date']);
        $breaks = DB::table('academic.holidays')
            ->where('academic_year_id', $academicYearId)
            ->whereNull('school_id')
            ->orderBy('start_date')
            ->orderBy('id')
            ->get(['id', 'name', 'holiday_type', 'start_date', 'end_date']);
        $events = DB::table('academic.year_events')
            ->where('academic_year_id', $academicYearId)
            ->orderBy('start_date')
            ->orderBy('id')
            ->get(['id', 'name', 'event_type', 'start_date', 'end_date']);

        return [
            'year' => $this->year($year),
            'terms' => $terms->map(static fn (object $t): array => [
                'id' => (int) $t->id,
                'code' => (string) $t->code,
                'name' => (string) $t->name,
                'order' => (int) $t->term_order,
                'start_date' => substr((string) $t->start_date, 0, 10),
                'end_date' => substr((string) $t->end_date, 0, 10),
            ])->all(),
            'breaks' => $breaks->map(static fn (object $h): array => [
                'id' => (int) $h->id,
                'name' => (string) $h->name,
                'type' => (int) $h->holiday_type,
                'start_date' => substr((string) $h->start_date, 0, 10),
                'end_date' => substr((string) $h->end_date, 0, 10),
            ])->all(),
            'events' => $events->map(static fn (object $e): array => [
                'id' => (int) $e->id,
                'name' => (string) $e->name,
                'type' => (int) $e->event_type,
                'start_date' => substr((string) $e->start_date, 0, 10),
                'end_date' => substr((string) $e->end_date, 0, 10),
            ])->all(),
        ];
    }

    /** @return array{id: int, code: string, name: string, start_date: string, end_date: string, is_current: bool, status: int, abbreviation: ?string, color_hue: ?int} */
    private function year(object $r): array
    {
        return [
            'id' => (int) $r->id,
            'code' => (string) $r->code,
            'name' => (string) $r->name,
            'start_date' => substr((string) $r->start_date, 0, 10),
            'end_date' => substr((string) $r->end_date, 0, 10),
            'is_current' => (bool) $r->is_current,
            'status' => (int) $r->status,
            'abbreviation' => $r->abbreviation !== null ? (string) $r->abbreviation : null,
            'color_hue' => $r->color_hue !== null ? (int) $r->color_hue : null,
        ];
    }
}
