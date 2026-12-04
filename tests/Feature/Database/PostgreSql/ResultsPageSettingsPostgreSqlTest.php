<?php

namespace Tests\Feature\Database\PostgreSql;

use App\Database\SchemaHelper;
use App\Models\User;
use Database\Seeders\SecurityPermissionSeeder;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\InteractsWithSecurity;
use Tests\Support\Database\PostgreSqlIntegrationTestCase;

/** «النتائج» page settings are stored per school, year and page (owner's request, 2026-12-01). */
final class ResultsPageSettingsPostgreSqlTest extends PostgreSqlIntegrationTestCase
{
    use InteractsWithSecurity;

    private function user(string $role, int $school): User
    {
        $user = User::factory()->create();
        app(SecurityPermissionSeeder::class)->{'grant'.$role}($user, $school);

        return $user;
    }

    #[Test]
    public function settings_are_stored_versioned_and_shown_again(): void
    {
        $school = $this->createSchool('SCH-RPS', 'Results settings');
        $year = $this->createAcademicYear('AY-RPS');
        DB::table(SchemaHelper::qualified('academic', 'academic_years'))->update(['is_current' => false]);
        DB::table(SchemaHelper::qualified('academic', 'academic_years'))->where('id', $year)->update(['is_current' => true]);
        $manager = $this->user('ResultsManager', $school);
        $send = fn (User $as, string $page, array $settings, string $key, ?int $version = null) => $this->actingAs($as)
            ->withSession(['current_school_id' => $school, 'current_academic_year_id' => $year])
            ->from('/results/'.$page)
            ->post('/results/settings/'.$page, ['settings' => $settings, 'version' => $version], ['X-Idempotency-Key' => $key]);

        $send($manager, 'appeals', ['enabled' => true, 'days' => '7'], 'rps-1')->assertSessionHas('success', 'results.settingsTable.storedSaved');
        $send($manager, 'entry-window', ['open' => ['1:0:2:A'], 'published' => []], 'rps-2')->assertSessionHas('success');
        $send($manager, 'appeals', ['enabled' => false, 'days' => '3'], 'rps-3', 1)->assertSessionHas('success');
        $send($manager, 'appeals', ['enabled' => true], 'rps-stale', 1)->assertSessionHas('error', 'results.settings.stale');

        $row = DB::table(SchemaHelper::qualified('results', 'page_settings'))->where('page', 'appeals')->first();
        $this->assertSame(2, (int) $row->version);
        $this->assertSame(['days' => '3', 'enabled' => false], json_decode((string) $row->settings, true));
        $this->assertSame(2, DB::table(SchemaHelper::qualified('results', 'page_setting_events'))->where('page', 'appeals')->count(), 'every version kept');

        $this->actingAs($manager)->withSession(['current_school_id' => $school, 'current_academic_year_id' => $year])
            ->get('/results/appeals')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('resultsSettings.version', 2)->where('resultsSettings.settings.days', '3'));

        $viewer = $this->user('ResultsViewer', $school);
        $send($viewer, 'appeals', ['enabled' => true], 'rps-viewer')->assertSessionHas('error', 'results.settings.forbidden');
        $this->actingAs($manager)->withSession(['current_school_id' => $school])->post('/results/settings/other', ['settings' => []], ['X-Idempotency-Key' => 'rps-x'])->assertNotFound();

        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table(SchemaHelper::qualified('results', 'page_settings'))->delete();
    }
}
