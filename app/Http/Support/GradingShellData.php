<?php

namespace App\Http\Support;

use App\Application\Grading\Contracts\GradingSettingsStorePort;
use App\Application\Grading\Queries\GradingQueries;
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
    ) {}

    /** @return array<string, mixed> */
    public function build(Request $request, int $schoolId, int $userId, int $yearId): array
    {
        $date = $request->query('date');
        $today = now()->toDateString();
        $date = is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1 ? $date : $today;
        $d = $this->queries->reads()->dashboard($schoolId, $yearId);

        return [
            'date' => $date,
            'today' => $today,
            'weekday' => (int) date('w', (int) strtotime($date)),
            'abilities' => $this->queries->abilities($userId, $schoolId),
            // The side panel's filter buttons (branches, specializations, classes, sections, subjects).
            'lookups' => $this->queries->reads()->lookups($schoolId, $yearId),
            // «التنسيق الشرطي» of the marks (owner's request, 2026-12-04), stored per school and year.
            'formatting' => $this->settings->find($schoolId, $yearId, 'format'),
            'totals' => [
                'students' => $d['students'],
                'sections' => $d['sections'],
                'marks' => $d['marks'],
                'approved' => $d['sheets']['approved'] + $d['sheets']['locked'],
                'sheets' => array_sum($d['sheets']),
            ],
            'counts' => [
                'schemes' => $d['plans']['active'] + $d['plans']['draft'],
                'gradebook' => $d['sheets']['draft'],
                'review' => $d['sheets']['submitted'] + $d['sheets']['under_review'],
                'results' => array_sum($d['results']),
                'adjustments' => $d['adjustments_pending'],
                'exemptions' => $d['exemptions_pending'],
            ],
        ];
    }
}
