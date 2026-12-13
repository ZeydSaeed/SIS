<?php

namespace App\Application\Academic\Contracts;

/** Reads of «السنوات الدراسية». */
interface AcademicYearReadRepositoryInterface
{
    /**
     * Every year, newest first, with its counts (active terms, shared breaks, other items) — one query.
     *
     * @return list<array{id: int, code: string, name: string, start_date: string, end_date: string, is_current: bool, status: int, abbreviation: ?string, color_hue: ?int, terms_count: int, breaks_count: int, events_count: int}>
     */
    public function overview(): array;

    /**
     * One year with its active terms, its shared breaks (school_id NULL) and its other items, each in date order.
     *
     * @return array{year: array<string, mixed>, terms: list<array<string, mixed>>, breaks: list<array<string, mixed>>, events: list<array<string, mixed>>}|null
     */
    public function calendar(int $academicYearId): ?array;
}
