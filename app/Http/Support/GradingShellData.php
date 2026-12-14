<?php

namespace App\Http\Support;

use App\Application\Grading\Contracts\GradingSettingsStorePort;
use App\Application\Grading\Queries\GradingQueries;
use App\Security\Context\DepartmentScope;
use Illuminate\Http\Request;

/**
 * The «نظام الدرجات» page shell (side panel lookups, totals, counts, abilities, formatting) — shared by the grading
 * controllers and the section sheet served in «نتائج الطلاب» (owner's request, 2026-12-07).
 */
final class GradingShellData
{
    public function __construct(
        private readonly GradingQueries $queries,
        private readonly GradingSettingsStorePort $settings,
        private readonly DepartmentScope $scope,
    ) {}

    /** @return array<string, mixed> */
    public function build(Request $request, int $schoolId, int $userId, int $yearId): array
    {
        $date = $request->query('date');
        $today = now()->toDateString();
        $date = is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1 ? $date : $today;
        // A department-bound user (PD-018): the totals of his departments.
        $d = $this->queries->reads()->dashboard($schoolId, $yearId, $this->scope->restricted() ? ['department_id' => $this->scope->ids()] : []);

        return [
            'date' => $date,
            'today' => $today,
            'weekday' => (int) date('w', (int) strtotime($date)),
            'abilities' => $this->queries->abilities($userId, $schoolId),
            // The side panel's filter buttons (branches, specializations, classes, sections, subjects).
            'lookups' => $this->narrow($this->queries->reads()->lookups($schoolId, $yearId)),
            // «التنسيق الشرطي» of the marks (owner's request, 2026-12-04), stored per school and year.
            'formatting' => $this->settings->find($schoolId, $yearId, 'format'),
            'totals' => [
                'students' => $d['students'],
                'sections' => $d['sections'],
                'marks' => $d['marks'],
                'approved' => $d['sheets']['approved'] + $d['sheets']['locked'],
                'sheets' => array_sum($d['sheets']),
            ],
            // The rail's badges = the work waiting, exact (owner's request, 2026-12-08): active schemes, draft sheets
            // being entered, sheets waiting for approval, students with results, proposals waiting. Every page has
            // one (owner's request, 2026-12-15): the board = all sheets, the reports = the students, the assignments
            // = the active ones. A user bound to departments (PD-018) gets his departments' counts ($d is narrowed).
            'counts' => [
                'dashboard' => array_sum($d['sheets']),
                'schemes' => $d['plans']['active'],
                'gradebook' => $d['sheets']['draft'],
                'review' => $d['sheets']['submitted'] + $d['sheets']['under_review'],
                'results' => $d['result_students'] ?? 0,
                'adjustments' => $d['adjustments_pending'],
                'exemptions' => $d['exemptions_pending'],
                'reports' => $d['students'],
                'assignments' => $d['assignments_active'] ?? 0,
            ],
        ];
    }

    /**
     * «رئيس القسم» (PD-018): the panel offers only his departments, their branches and the curricula of those
     * departments (a curriculum of the whole branch too).
     *
     * @param  array<string, mixed>  $lookups
     * @return array<string, mixed>
     */
    private function narrow(array $lookups): array
    {
        $ids = $this->scope->ids();
        if ($ids === null) {
            return $lookups;
        }
        $rows = static fn (string $key): array => is_array($lookups[$key] ?? null) ? $lookups[$key] : [];
        $departments = array_values(array_filter($rows('departments'), static fn ($d): bool => is_array($d) && in_array((int) ($d['id'] ?? 0), $ids, true)));
        $branches = array_map(static fn (array $d): int => (int) ($d['branch_id'] ?? 0), $departments);
        $lookups['departments'] = $departments;
        $lookups['branches'] = array_values(array_filter($rows('branches'), static fn ($b): bool => is_array($b) && in_array((int) ($b['id'] ?? 0), $branches, true)));
        $lookups['curricula'] = array_values(array_filter($rows('curricula'), static fn ($c): bool => is_array($c)
            && (($c['department_id'] ?? null) === null ? in_array((int) ($c['branch_id'] ?? 0), $branches, true) : in_array((int) $c['department_id'], $ids, true))));

        return $lookups;
    }
}
