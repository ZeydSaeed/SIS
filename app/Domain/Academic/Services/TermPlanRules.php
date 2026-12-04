<?php

namespace App\Domain\Academic\Services;

use App\Domain\Academic\Exceptions\AcademicTermException;

/**
 * The terms of one academic year — two terms, three, courses, Bologna semesters or the school's own pattern
 * (owner's request, 2026-12-04): codes and orders unique, dates inside the year, no overlap, at least one term.
 */
final class TermPlanRules
{
    /**
     * @param  list<array{id: ?int, code: string, name: string, order: int, start: string, end: string}>  $terms
     * @return list<array{id: ?int, code: string, name: string, order: int, start: string, end: string}>
     */
    public static function check(array $terms, string $yearStart, string $yearEnd): array
    {
        if ($terms === []) {
            throw AcademicTermException::empty();
        }
        $out = [];
        $codes = [];
        $orders = [];
        $date = '/^\d{4}-\d{2}-\d{2}$/';
        foreach ($terms as $t) {
            $code = strtoupper(trim($t['code']));
            $name = trim($t['name']);
            if ($code === '' || mb_strlen($code) > 20 || $name === '' || mb_strlen($name) > 100 || $t['order'] < 1 || $t['order'] > 20
                || preg_match($date, $t['start']) !== 1 || preg_match($date, $t['end']) !== 1 || $t['start'] > $t['end']) {
                throw AcademicTermException::invalid();
            }
            if (isset($codes[$code]) || isset($orders[$t['order']])) {
                throw AcademicTermException::duplicate();
            }
            if ($t['start'] < substr($yearStart, 0, 10) || $t['end'] > substr($yearEnd, 0, 10)) {
                throw AcademicTermException::outsideYear();
            }
            $codes[$code] = true;
            $orders[$t['order']] = true;
            $out[] = ['id' => $t['id'], 'code' => $code, 'name' => $name, 'order' => $t['order'], 'start' => $t['start'], 'end' => $t['end']];
        }
        $byStart = $out;
        usort($byStart, static fn (array $a, array $b): int => strcmp($a['start'], $b['start']));
        for ($i = 1; $i < count($byStart); $i++) {
            if ($byStart[$i]['start'] <= $byStart[$i - 1]['end']) {
                throw AcademicTermException::overlap();
            }
        }

        return $out;
    }
}
