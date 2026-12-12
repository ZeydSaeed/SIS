<?php

namespace Tests\Scratch;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\Grading\GradingOracle as O;
use Tests\TestCase;

/**
 * QA GATE 2 — read-only reconciliation of the stored «نظام الدرجات» results against the independent oracle
 * (tests/Support/Grading/GradingOracle). Runs on a sis_e2e_qa* copy only; reads, never writes.
 *
 * DB_DATABASE=sis_e2e_qa_grading SIS_PGSQL_TEST_DATABASE=sis_e2e_qa_grading SIS_DESTRUCTIVE_ALLOWED_DATABASES=sis_e2e_qa_grading \
 * RECON_OUT=<file.json> php -d memory_limit=2G vendor/bin/phpunit -c phpunit.database-pgsql.xml scripts/quality/GradingReconciliationTest.php
 *
 * Supports schemes of the DEC-062 shape (final = mean(coursework, final exam); coursework = mean(term 1 average,
 * mid-year, term 2 average); term average = mean of its months), which is what the template and sis:grading-demo build.
 */
final class GradingReconciliationTest extends TestCase
{
    private const STATUS = [1 => 'passed', 2 => 'failed', 3 => 'exempt', 4 => 'incomplete', 5 => 'absent'];

    #[Test]
    public function stored_results_match_the_oracle(): void
    {
        $db = DB::connection()->getDatabaseName();
        $this->assertStringStartsWith('sis_e2e_qa', $db, 'isolation: refusing to run on '.$db);

        $report = ['database' => $db, 'results' => 0, 'mismatches' => [], 'decision_students' => 0, 'decision_mismatches' => [], 'invariants' => []];

        // Invariants first — they make every later comparison meaningful.
        $report['invariants']['duplicate_current_results'] = (int) DB::selectOne('SELECT count(*) n FROM (SELECT 1 FROM grading.subject_results WHERE is_current GROUP BY school_id, academic_year_id, enrollment_id, subject_id HAVING count(*) > 1) x')->n;
        $report['invariants']['duplicate_current_marks'] = (int) DB::selectOne('SELECT count(*) n FROM (SELECT 1 FROM exams.student_grades WHERE is_current AND assessment_item_id IS NOT NULL GROUP BY academic_year_id, enrollment_id, subject_id, assessment_item_id HAVING count(*) > 1) x')->n;
        $report['invariants']['results_on_unapproved_sheets'] = (int) DB::selectOne('SELECT count(*) n FROM grading.subject_results r WHERE r.is_current AND EXISTS (SELECT 1 FROM grading.gradebook_sheets s WHERE s.school_id = r.school_id AND s.academic_year_id = r.academic_year_id AND s.subject_id = r.subject_id AND s.section_id = r.section_id AND s.status NOT IN (4, 5))')->n; // Approved / Locked

        $plans = [];
        foreach (DB::select('SELECT id, pass_score, decimals, decision_cap FROM exams.assessment_plans') as $p) {
            $items = DB::select('SELECT id, parent_id, kind, aggregation, sources, is_final FROM exams.assessment_plan_items WHERE plan_id = ? ORDER BY sort_order, id', [$p->id]);
            $byId = [];
            foreach ($items as $i) {
                $i->sources = $i->sources === null ? [] : array_map('intval', json_decode($i->sources, true));
                $byId[$i->id] = $i;
            }
            $final = array_values(array_filter($items, static fn ($i): bool => (bool) $i->is_final))[0] ?? null;
            if ($final === null || count($final->sources) !== 2) {
                continue; // not the DEC-062 shape
            }
            [$cwId, $finId] = $final->sources;
            [$avg1, $midId, $avg2] = $byId[$cwId]->sources;
            $plans[$p->id] = [
                'decimals' => (int) $p->decimals, 'pass' => $p->pass_score, 'cap' => $p->decision_cap,
                't1' => $byId[$avg1]->sources, 'mid' => $midId, 't2' => $byId[$avg2]->sources, 'fin' => $finId,
            ];
        }
        $this->assertNotEmpty($plans, 'no DEC-062-shaped plan found');

        $results = DB::select('SELECT r.id, r.plan_id, r.enrollment_id, r.subject_id, r.raw_score, r.adjustment_total, r.final_score, r.pass_score, r.status, s.pass_grade
            FROM grading.subject_results r JOIN curriculum.subjects s ON s.id = r.subject_id WHERE r.is_current ORDER BY r.enrollment_id, r.subject_id');
        $marks = [];
        foreach (DB::select('SELECT enrollment_id, subject_id, assessment_item_id, score, is_absent, is_excused FROM exams.student_grades WHERE is_current AND assessment_item_id IS NOT NULL') as $g) {
            $marks[$g->enrollment_id][$g->subject_id][$g->assessment_item_id] = $g->is_absent
                ? ['state' => $g->is_excused ? 'excused' : 'absent', 'score' => null]
                : ['state' => 'scored', 'score' => $g->score];
        }
        $adjustments = [];
        foreach (DB::select('SELECT enrollment_id, subject_id, adjustment_type, amount, reference FROM grading.adjustments WHERE status = 2 ORDER BY id') as $a) {
            $adjustments[$a->enrollment_id][$a->subject_id][] = $a;
        }

        // DEC-078 default priorities (no kept settings in a fresh QA copy): specialization (2), basic (1), practical (3),
        // theory (4); a subject ranks by the first of its types in that list.
        $this->assertSame(0, (int) DB::selectOne("SELECT count(*) n FROM grading.page_settings WHERE key LIKE '%decision%'")->n, 'kept decision priorities: extend the oracle inputs');
        $types = [];
        foreach (DB::select('SELECT id AS subject_id, subject_type FROM curriculum.subjects UNION SELECT subject_id, subject_type FROM curriculum.subject_types') as $t) {
            $types[(int) $t->subject_id][] = (int) $t->subject_type;
        }
        $rank = static function (int $subjectId) use ($types): ?int {
            foreach ([2, 1, 3, 4] as $i => $type) {
                if (in_array($type, $types[$subjectId] ?? [], true)) {
                    return $i;
                }
            }

            return null;
        };

        $perStudent = [];
        foreach ($results as $r) {
            $plan = $plans[$r->plan_id] ?? null;
            if ($plan === null) {
                continue;
            }
            $report['results']++;
            $m = $marks[$r->enrollment_id][$r->subject_id] ?? [];
            $pick = static fn (int $item): array => $m[$item] ?? ['state' => 'missing', 'score' => null];
            $adj = array_map(static fn ($a): array => ['capped' => (int) $a->adjustment_type === 1, 'amount' => (string) $a->amount], $adjustments[$r->enrollment_id][$r->subject_id] ?? []);
            $expectedPass = $plan['pass'] ?? sprintf('%.2f', (float) ($r->pass_grade ?? 50));
            $o = O::subject(array_map($pick, $plan['t1']), $pick($plan['mid']), array_map($pick, $plan['t2']), $pick($plan['fin']), $plan['decimals'], $expectedPass, $plan['cap'], $adj);

            $norm = static fn (?string $v, int $d): ?string => $v === null ? null : number_format((float) $v, $d, '.', '');
            $stored = [
                'raw' => $norm($r->raw_score, $plan['decimals']),
                'final' => $norm($r->final_score, $plan['decimals']),
                'status' => self::STATUS[(int) $r->status] ?? (string) $r->status,
                'pass' => $norm($r->pass_score, 2),
            ];
            $expected = ['raw' => $o['raw'], 'final' => $o['finalScore'], 'status' => $o['status'], 'pass' => $norm($expectedPass, 2)];
            if ($stored !== $expected) {
                $report['mismatches'][] = ['result_id' => $r->id, 'enrollment' => $r->enrollment_id, 'subject' => $r->subject_id, 'stored' => $stored, 'oracle' => $expected, 'marks' => $m, 'adjustments' => $adj];
            }

            // Inputs of the decision allocation: the mark before automatic decisions.
            $manual = array_values(array_filter($adjustments[$r->enrollment_id][$r->subject_id] ?? [], static fn ($a): bool => $a->reference !== 'قرار-تلقائي'));
            $before = O::subject(array_map($pick, $plan['t1']), $pick($plan['mid']), array_map($pick, $plan['t2']), $pick($plan['fin']), $plan['decimals'], $expectedPass, $plan['cap'],
                array_map(static fn ($a): array => ['capped' => (int) $a->adjustment_type === 1, 'amount' => (string) $a->amount], $manual));
            $auto = array_sum(array_map(static fn ($a): float => (float) $a->amount, array_filter($adjustments[$r->enrollment_id][$r->subject_id] ?? [], static fn ($a): bool => $a->reference === 'قرار-تلقائي')));
            $perStudent[$r->enrollment_id]['cap'] = $plan['cap'];
            $perStudent[$r->enrollment_id]['subjects'][] = [
                'subject_id' => (int) $r->subject_id, 'final' => $before['finalScore'], 'pass' => $expectedPass, 'component_failed' => false,
                'incomplete' => $before['finalScore'] === null,
            ] + ($rank((int) $r->subject_id) === null ? [] : ['rank' => $rank((int) $r->subject_id)]);
            if ($auto > 0) {
                $perStudent[$r->enrollment_id]['given'][(int) $r->subject_id] = sprintf('%.2f', $auto);
            }
        }

        foreach ($perStudent as $enrollmentId => $s) {
            if ($s['cap'] === null) {
                continue;
            }
            $report['decision_students']++;
            $expected = O::allocateForVerdict($s['subjects'], (string) $s['cap']);
            ksort($expected);
            $given = $s['given'] ?? [];
            ksort($given);
            if ($expected !== $given) {
                $report['decision_mismatches'][] = ['enrollment' => $enrollmentId, 'stored' => $given, 'oracle' => $expected];
            }
        }

        file_put_contents((string) getenv('RECON_OUT'), json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        $this->assertSame(0, $report['invariants']['duplicate_current_results']);
        $this->assertSame(0, $report['invariants']['duplicate_current_marks']);
        $this->assertSame([], array_slice($report['mismatches'], 0, 3), count($report['mismatches']).' result mismatches');
        $this->assertSame([], array_slice($report['decision_mismatches'], 0, 3), count($report['decision_mismatches']).' decision mismatches');
    }
}
