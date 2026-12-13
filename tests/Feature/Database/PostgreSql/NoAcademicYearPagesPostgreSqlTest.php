<?php

namespace Tests\Feature\Database\PostgreSql;

use App\Models\User;
use App\Support\Ops\OpsWorkspaceBootstrap;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\Database\PostgreSqlIntegrationTestCase;

/**
 * A fresh database has a school but no academic year yet: «القبول» opens empty (was a 500 TypeError) and
 * «نظام الدرجات» shows a notice page (was a blank 404).
 */
final class NoAcademicYearPagesPostgreSqlTest extends PostgreSqlIntegrationTestCase
{
    #[Test]
    public function pages_open_when_no_academic_year_exists(): void
    {
        $user = User::factory()->create();
        config(['security.ops_bootstrap_enabled' => true]);
        $context = app(OpsWorkspaceBootstrap::class)->bootstrapFor($user);
        DB::statement('TRUNCATE TABLE academic.academic_years CASCADE');
        $this->assertSame(0, DB::table('academic.academic_years')->count());

        $this->actingAs($user);
        $this->withSession(['current_school_id' => $context['school_id']]);

        $this->get('/admission')->assertOk()->assertInertia(fn ($page) => $page
            ->component('admission/index')
            ->where('filters.academic_year_id', null)
            ->where('workspace.periods', [])
            ->has('workspace.school_options', 1));

        foreach (['/admission/submitted', '/admission/follow-up'] as $path) {
            $this->get($path)->assertOk();
        }

        foreach (['/exams', '/exams/dashboard', '/exams/gradebook'] as $path) {
            $this->get($path)->assertStatus(409)->assertInertia(fn ($page) => $page
                ->component('errors/academic-year-required'));
        }
    }
}
