<?php

namespace Tests\Feature\Database\PostgreSql;

use App\Domain\Academic\Services\DefaultTermPlan;
use App\Models\User;
use App\Support\Ops\OpsWorkspaceBootstrap;
use Database\Seeders\SecurityPermissionSeeder;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\Database\PostgreSqlIntegrationTestCase;

/**
 * «السنوات الدراسية» (owner's requests, 2026-12-13): the list (states, colours, current year, safe delete) and each
 * year's page — terms set by the owner, breaks shared by every school, other dated items.
 */
final class AcademicYearsPagePostgreSqlTest extends PostgreSqlIntegrationTestCase
{
    private int $schoolId;

    private function manager(): User
    {
        $user = User::factory()->create();
        config(['security.ops_bootstrap_enabled' => true]);
        $context = app(OpsWorkspaceBootstrap::class)->bootstrapFor($user);
        $this->schoolId = $context['school_id'];
        $this->actingAs($user)->withSession(['current_school_id' => $this->schoolId]);

        return $user;
    }

    /** @param  array<string, mixed>  $data */
    private function write(string $method, string $url, array $data = [], string $key = '')
    {
        return $this->withHeader('X-Idempotency-Key', $key !== '' ? $key : 'test-'.bin2hex(random_bytes(6)))
            ->{$method}($url, $data);
    }

    /** @return array<string, mixed> a year 2091-2092 with three terms, two breaks and one exam period */
    private function yearPayload(array $override = []): array
    {
        return array_replace([
            'code' => 'QA-2091',
            'name' => 'السنة الدراسية 2091-2092',
            'start_date' => '2091-09-01',
            'end_date' => '2092-06-30',
            'year_status' => 1,
            'terms' => [
                ['id' => null, 'code' => 'T1', 'name' => 'الفصل الأول', 'start_date' => '2091-09-01', 'end_date' => '2091-12-15'],
                ['id' => null, 'code' => 'T2', 'name' => 'الفصل الثاني', 'start_date' => '2092-01-01', 'end_date' => '2092-03-20'],
                ['id' => null, 'code' => 'T3', 'name' => 'الفصل الثالث', 'start_date' => '2092-04-01', 'end_date' => '2092-06-30'],
            ],
            'breaks' => [
                ['id' => null, 'name' => 'العطلة الربيعية', 'type' => 4, 'start_date' => '2092-03-21', 'end_date' => '2092-03-31'],
                ['id' => null, 'name' => 'عطلة نصف السنة', 'type' => 3, 'start_date' => '2091-12-16', 'end_date' => '2091-12-31'],
            ],
            'events' => [
                ['id' => null, 'name' => 'امتحانات نصف السنة', 'type' => 1, 'start_date' => '2091-12-01', 'end_date' => '2091-12-15'],
            ],
        ], $override);
    }

    private function yearId(string $code = 'QA-2091'): int
    {
        return (int) DB::table('academic.academic_years')->where('code', $code)->value('id');
    }

    #[Test]
    public function default_terms_split_the_year_in_two_without_overlap(): void
    {
        $terms = DefaultTermPlan::halves('2027-09-01', '2028-06-30');

        $this->assertSame(['T1', 'T2'], array_column($terms, 'code'));
        $this->assertSame('2027-09-01', $terms[0]['start']);
        $this->assertSame('2028-06-30', $terms[1]['end']);
        $this->assertSame((new \DateTimeImmutable($terms[0]['end']))->modify('+1 day')->format('Y-m-d'), $terms[1]['start']);
    }

    #[Test]
    public function a_year_is_added_with_its_terms_breaks_and_items_and_shown_on_its_page(): void
    {
        $this->manager();

        $this->get('/organization/academic-years')->assertOk()->assertInertia(fn ($page) => $page
            ->component('organization/academic-years')
            ->where('authorization.can_manage', true)
            ->has('counts'));
        $this->get('/organization/academic-years/create')->assertOk()->assertInertia(fn ($page) => $page
            ->component('organization/academic-year')
            ->where('year_id', null)
            ->has('default_terms', 2));

        $this->write('post', '/organization/academic-years', $this->yearPayload(), 'year-create-1')->assertSessionHasNoErrors();
        $id = $this->yearId();
        $this->assertGreaterThan(0, $id);
        $this->assertSame(3, DB::table('academic.terms')->where('academic_year_id', $id)->where('status', 1)->count());
        $this->assertSame(2, DB::table('academic.holidays')->where('academic_year_id', $id)->whereNull('school_id')->count());
        $this->assertSame(1, DB::table('academic.year_events')->where('academic_year_id', $id)->count());
        $this->assertSame(1, (int) DB::table('pg_class')->where('relname', 'student_grades_ay_'.$id)->count());

        // A retried request (same key) adds nothing; the same code again is refused.
        $this->write('post', '/organization/academic-years', $this->yearPayload(), 'year-create-1')->assertSessionHasNoErrors();
        $this->write('post', '/organization/academic-years', $this->yearPayload(['name' => 'مكرر']))
            ->assertSessionHasErrors(['academic_year' => 'academic.year_code_taken']);
        $this->assertSame(1, DB::table('academic.academic_years')->where('code', 'QA-2091')->count());

        $this->get("/organization/academic-years/{$id}")->assertOk()->assertInertia(fn ($page) => $page
            ->component('organization/academic-year')
            ->where('year_id', $id)
            ->has('calendar.terms', 3)
            ->has('calendar.breaks', 2)
            ->has('calendar.events', 1));

        // The list counts them.
        $this->get('/organization/academic-years?search=QA-2091')->assertOk()->assertInertia(fn ($page) => $page
            ->has('years', 1)
            ->where('years.0.terms_count', 3)
            ->where('years.0.breaks_count', 2)
            ->where('years.0.events_count', 1));
    }

    #[Test]
    public function the_year_page_save_changes_removes_and_checks_the_calendar(): void
    {
        $this->manager();
        $this->write('post', '/organization/academic-years', $this->yearPayload())->assertSessionHasNoErrors();
        $id = $this->yearId();
        $calendar = fn () => [
            'terms' => DB::table('academic.terms')->where('academic_year_id', $id)->where('status', 1)->orderBy('term_order')->get(['id', 'code', 'name', 'start_date', 'end_date'])
                ->map(fn ($t) => ['id' => (int) $t->id, 'code' => $t->code, 'name' => $t->name, 'start_date' => substr((string) $t->start_date, 0, 10), 'end_date' => substr((string) $t->end_date, 0, 10)])->all(),
            'breaks' => DB::table('academic.holidays')->where('academic_year_id', $id)->whereNull('school_id')->orderBy('start_date')->get(['id', 'name', 'holiday_type', 'start_date', 'end_date'])
                ->map(fn ($h) => ['id' => (int) $h->id, 'name' => $h->name, 'type' => (int) $h->holiday_type, 'start_date' => substr((string) $h->start_date, 0, 10), 'end_date' => substr((string) $h->end_date, 0, 10)])->all(),
        ];

        // Keep the terms, keep one break, add an end-of-year break; drop the exam period.
        $current = $calendar();
        $this->write('patch', "/organization/academic-years/{$id}", [
            'name' => 'سنة معدلة',
            'start_date' => '2091-09-01',
            'end_date' => '2092-07-31',
            'year_status' => 3,
            'terms' => $current['terms'],
            'breaks' => [$current['breaks'][0], ['id' => null, 'name' => 'عطلة نهاية السنة', 'type' => 5, 'start_date' => '2092-07-01', 'end_date' => '2092-07-31']],
            'events' => [],
        ])->assertSessionHasNoErrors();
        $this->assertSame('سنة معدلة', DB::table('academic.academic_years')->where('id', $id)->value('name'));
        $this->assertSame(3, (int) DB::table('academic.academic_years')->where('id', $id)->value('status'));
        $this->assertSame([3, 5], DB::table('academic.holidays')->where('academic_year_id', $id)->whereNull('school_id')->orderBy('holiday_type')->pluck('holiday_type')->map(fn ($v) => (int) $v)->all());
        $this->assertSame(0, DB::table('academic.year_events')->where('academic_year_id', $id)->count());

        // A break outside the year and overlapping terms are refused; nothing changes.
        $this->write('patch', "/organization/academic-years/{$id}", [
            'name' => 'x', 'start_date' => '2091-09-01', 'end_date' => '2092-07-31', 'year_status' => 3,
            'terms' => $current['terms'],
            'breaks' => [['id' => null, 'name' => 'خارج', 'type' => 4, 'start_date' => '2092-08-01', 'end_date' => '2092-08-05']],
            'events' => [],
        ])->assertSessionHasErrors(['academic_year' => 'academic.year_break_outside_year']);
        $overlap = $current['terms'];
        $overlap[1]['start_date'] = '2091-12-01';
        $this->write('patch', "/organization/academic-years/{$id}", [
            'name' => 'x', 'start_date' => '2091-09-01', 'end_date' => '2092-07-31', 'year_status' => 3,
            'terms' => $overlap, 'breaks' => [], 'events' => [],
        ])->assertSessionHasErrors(['academic_year' => 'academic.terms.overlap']);
        $this->assertSame('سنة معدلة', DB::table('academic.academic_years')->where('id', $id)->value('name'));
    }

    #[Test]
    public function states_colour_current_year_and_copy(): void
    {
        $this->manager();
        $this->write('post', '/organization/academic-years', $this->yearPayload(['year_status' => 3]))->assertSessionHasNoErrors();
        $id = $this->yearId();

        // Only an active year becomes current.
        $this->write('post', "/organization/academic-years/{$id}/current")->assertSessionHasErrors(['academic_year' => 'academic.year_not_active']);
        $this->write('post', '/organization/academic-years/status', ['ids' => [$id], 'year_status' => 1])->assertSessionHasNoErrors();
        $this->write('post', "/organization/academic-years/{$id}/current")->assertSessionHasNoErrors();
        $this->assertSame([$id], DB::table('academic.academic_years')->where('is_current', true)->pluck('id')->map(fn ($v) => (int) $v)->all());

        // The current year stays active.
        $this->write('post', '/organization/academic-years/status', ['ids' => [$id], 'year_status' => 4])
            ->assertSessionHasErrors(['academic_year' => 'academic.year_current_must_be_active']);

        // «تلوين» (ids as «1,2» from the colour dialog).
        $this->write('patch', '/organization/academic-years/appearance', ['ids' => (string) $id, 'abbreviation' => '91', 'color_hue' => 120])->assertSessionHasNoErrors();
        $this->assertSame(120, (int) DB::table('academic.academic_years')->where('id', $id)->value('color_hue'));

        // «نسخ كسنة جديدة»: a draft one year later, nothing written.
        $before = DB::table('academic.academic_years')->count();
        $this->get("/organization/academic-years/create?from={$id}")->assertOk()->assertInertia(fn ($page) => $page
            ->where('calendar.year.code', 'QA-2092')
            ->where('calendar.year.start_date', '2092-09-01')
            ->where('calendar.year.status', 3)
            ->has('calendar.terms', 3)
            ->where('calendar.terms.0.id', null)
            ->where('calendar.breaks.0.start_date', '2092-12-16')
            ->where('calendar.breaks.1.start_date', '2093-03-21'));
        $this->assertSame($before, DB::table('academic.academic_years')->count());
    }

    #[Test]
    public function delete_is_safe(): void
    {
        $this->manager();
        $this->write('post', '/organization/academic-years', $this->yearPayload())->assertSessionHasNoErrors();
        $id = $this->yearId();

        // A school's own holiday in the year keeps it.
        DB::table('academic.holidays')->insert(['academic_year_id' => $id, 'school_id' => $this->schoolId, 'name' => 'مدرسية', 'start_date' => '2091-10-01', 'end_date' => '2091-10-01', 'holiday_type' => 2, 'status' => 1]);
        $this->write('post', '/organization/academic-years/delete', ['ids' => [$id]])->assertSessionHasErrors('academic_year');
        $this->assertSame(1, DB::table('academic.academic_years')->where('id', $id)->count());

        // Unused: the year goes with its terms, breaks and items.
        DB::table('academic.holidays')->where('academic_year_id', $id)->whereNotNull('school_id')->delete();
        $this->write('post', '/organization/academic-years/delete', ['ids' => [$id]])->assertSessionHasNoErrors();
        $this->assertSame(0, DB::table('academic.academic_years')->where('id', $id)->count());
        $this->assertSame(0, DB::table('academic.terms')->where('academic_year_id', $id)->count());
        $this->assertSame(0, DB::table('academic.year_events')->where('academic_year_id', $id)->count());

        // The current year is never deleted.
        $current = (int) DB::table('academic.academic_years')->where('is_current', true)->value('id');
        $this->write('post', '/organization/academic-years/delete', ['ids' => [$current]])->assertSessionHasErrors('academic_year');
        $this->assertSame(1, DB::table('academic.academic_years')->where('id', $current)->count());
    }

    #[Test]
    public function a_user_without_the_directorates_permission_cannot_change_years(): void
    {
        $this->manager();
        $user = User::factory()->create();
        (new SecurityPermissionSeeder)->assignRole($user, 'student_manager', $this->schoolId);
        $this->actingAs($user)->withSession(['current_school_id' => $this->schoolId]);

        $this->write('post', '/organization/academic-years', $this->yearPayload(['code' => 'NOPE']))->assertForbidden();
        $this->get('/organization/academic-years/create')->assertForbidden();
        $this->assertSame(0, (int) DB::table('academic.academic_years')->where('code', 'NOPE')->count());
    }
}
