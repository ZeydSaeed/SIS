<?php

namespace Tests\Scratch;

use App\Application\Grading\Queries\GradingQueries;
use App\Security\Context\SchoolContext;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * QA-D-005 guard — the exact output of GradingQueries::finalResults on a sis_e2e_qa* copy, without and with chosen
 * periods, as an md5 (plus peak memory). Run before and after a change: the fingerprints must be equal. Read only.
 */
final class FinalResultsFingerprintTest extends TestCase
{
    #[Test]
    public function fingerprint(): void
    {
        $this->assertStringStartsWith('sis_e2e_qa', DB::connection()->getDatabaseName());
        app(SchoolContext::class)->set(1);
        $year = (int) DB::table('academic.academic_years')->where('is_current', true)->value('id');
        $periods = DB::table('exams.assessment_plan_items as i')->join('exams.assessment_plans as p', 'p.id', '=', 'i.plan_id')
            ->where('p.status', 2)->where('i.kind', 2)->orderBy('i.id')->limit(2)->pluck('i.id')->map(static fn ($v): int => (int) $v)->all();

        $out = [];
        foreach (['no_periods' => [], 'with_periods' => ['period_id' => $periods]] as $label => $filters) {
            gc_collect_cycles();
            memory_reset_peak_usage();
            $base = memory_get_usage();
            $t = hrtime(true);
            $result = app(GradingQueries::class)->finalResults(1, $year, $filters, 3000);
            $out[$label] = [
                'md5' => md5((string) json_encode($result)),
                'students' => count($result['students']),
                'periods' => count($result['periods']),
                'peak_mb' => round((memory_get_peak_usage() - $base) / 1048576, 1),
                'ms' => round((hrtime(true) - $t) / 1e6),
            ];
            unset($result);
        }
        file_put_contents((string) getenv('FP_OUT'), json_encode($out, JSON_PRETTY_PRINT));
        $this->assertNotEmpty($out);
    }
}
