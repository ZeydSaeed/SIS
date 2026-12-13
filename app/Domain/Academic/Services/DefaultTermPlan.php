<?php

namespace App\Domain\Academic\Services;

/**
 * The terms a new academic year starts with (owner's request, 2026-12-13): two terms splitting the year's days in
 * half — «الفصل الأول» to the middle day, «الفصل الثاني» from the next day. They can be changed afterwards
 * («الفصول الدراسية» in «نظام الدرجات»).
 */
final class DefaultTermPlan
{
    /**
     * The terms a new year's page starts with, before its dates are known: two rows to date, add to or remove.
     *
     * @return list<array{id: null, code: string, name: string, order: int, start_date: string, end_date: string}>
     */
    public static function template(): array
    {
        return [
            ['id' => null, 'code' => 'T1', 'name' => 'الفصل الأول', 'order' => 1, 'start_date' => '', 'end_date' => ''],
            ['id' => null, 'code' => 'T2', 'name' => 'الفصل الثاني', 'order' => 2, 'start_date' => '', 'end_date' => ''],
        ];
    }

    /**
     * @return list<array{id: null, code: string, name: string, order: int, start: string, end: string}>
     */
    public static function halves(string $yearStart, string $yearEnd): array
    {
        $start = new \DateTimeImmutable($yearStart);
        $end = new \DateTimeImmutable($yearEnd);
        $days = (int) $start->diff($end)->days;
        $firstEnd = $start->modify('+'.intdiv($days, 2).' days');

        return [
            ['id' => null, 'code' => 'T1', 'name' => 'الفصل الأول', 'order' => 1, 'start' => $start->format('Y-m-d'), 'end' => $firstEnd->format('Y-m-d')],
            ['id' => null, 'code' => 'T2', 'name' => 'الفصل الثاني', 'order' => 2, 'start' => $firstEnd->modify('+1 day')->format('Y-m-d'), 'end' => $end->format('Y-m-d')],
        ];
    }
}
