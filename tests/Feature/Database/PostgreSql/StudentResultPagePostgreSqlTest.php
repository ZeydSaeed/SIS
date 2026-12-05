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

/**
 * «نتيجة الطالب» (/exams/transcript/{enrollment}, owner's request 2026-12-05): place and sequence, marks with
 * decision / exemption / teacher per subject, total, average, failed subjects, ranks in section and class, and the
 * individual and general exemptions — read from the current results only, scoped to the school and year.
 */
final class StudentResultPagePostgreSqlTest extends PostgreSqlIntegrationTestCase
{
    use InteractsWithSecurity;

    /** @return array<string, mixed> */
    private function scene(): array
    {
        $school = $this->createSchool('SCH-SR', 'Results');
        $year = $this->createAcademicYear('AY-SR');
        DB::statement("SELECT set_config('app.current_school_id', ?, false)", [(string) $school]);
        $branch = (int) DB::table(SchemaHelper::qualified('organization', 'branches'))->insertGetId([
            'school_id' => $school, 'code' => 'BR-SR', 'name' => 'صناعي', 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $subject = fn (string $name): int => (int) DB::table(SchemaHelper::qualified('curriculum', 'subjects'))->insertGetId([
            'code' => 'S'.substr(uniqid(), -6), 'name' => $name, 'subject_type' => 3, 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $math = $subject('رياضيات');
        $physics = $subject('فيزياء');
        $class = (int) $this->createClassForSchool($school, $year)->id;
        $sectionA = (int) $this->createSectionForClass($class)->id;
        $sectionB = (int) $this->createSectionForClass($class)->id;

        $enroll = function (string $name, int $section) use ($school, $year, $class, $branch): int {
            $e = $this->createActiveEnrollmentForSchool($school, $year);
            DB::table(SchemaHelper::qualified('enrollment', 'enrollments'))->where('id', $e->id)
                ->update(['class_id' => $class, 'section_id' => $section, 'branch_id' => $branch]);
            DB::table(SchemaHelper::qualified('students', 'students'))->where('id', $e->student_id)->update(['full_name' => $name]);

            return (int) $e->id;
        };
        $a = $enroll('أحمد', $sectionA);
        $b = $enroll('باسم', $sectionA);
        $c = $enroll('جاسم', $sectionA);
        $d = $enroll('دريد', $sectionB);

        $plan = (int) DB::table(SchemaHelper::qualified('exams', 'assessment_plans'))->insertGetId([
            'school_id' => $school, 'academic_year_id' => $year, 'code' => 'SR', 'name' => 'مخطط النتائج', 'status' => 2, 'version_no' => 1,
            'pass_score' => '50.00', 'decimals' => 2, 'effective_from' => '2026-09-01',
        ]);

        return compact('school', 'year', 'branch', 'math', 'physics', 'class', 'sectionA', 'sectionB', 'a', 'b', 'c', 'd', 'plan');
    }

    /** @param array<string, mixed> $s */
    private function addResult(array $s, int $enrollment, int $section, int $subject, ?string $final, int $status, string $adjustment = '0.00', ?array $exemption = null, array $nodes = []): void
    {
        $run = (int) DB::table(SchemaHelper::qualified('grading', 'calculation_runs'))->insertGetId([
            'school_id' => $s['school'], 'academic_year_id' => $s['year'], 'plan_id' => $s['plan'], 'subject_id' => $subject, 'section_id' => $section,
        ]);
        DB::table(SchemaHelper::qualified('grading', 'subject_results'))->insert([
            'school_id' => $s['school'], 'academic_year_id' => $s['year'], 'run_id' => $run, 'plan_id' => $s['plan'],
            'enrollment_id' => $enrollment,
            'student_id' => (int) DB::table(SchemaHelper::qualified('enrollment', 'enrollments'))->where('id', $enrollment)->value('student_id'),
            'subject_id' => $subject, 'section_id' => $section, 'raw_score' => $final === null ? null : bcsub($final, $adjustment, 2),
            'adjustment_total' => $adjustment, 'final_score' => $final, 'max_score' => '100.00', 'pass_score' => '50.00', 'status' => $status,
            'is_current' => true, 'input_fingerprint' => hash('sha256', uniqid('', true)),
            'trace' => json_encode(['nodes' => $nodes, 'exemption' => $exemption]), 'calculated_at' => '2026-12-01 10:00:00',
        ]);
    }

    /** @param array<string, mixed> $s */
    private function exemption(array $s, int $subject, array $place, int $method, ?string $score): int
    {
        return (int) DB::table(SchemaHelper::qualified('grading', 'exemptions'))->insertGetId([
            'school_id' => $s['school'], 'academic_year_id' => $s['year'], 'subject_id' => $subject, 'method' => $method, 'score' => $score,
            'reason' => 'سبب', 'reference' => 'REF-1', 'status' => 2,
            'requested_by' => User::factory()->create()->id, 'requested_at' => '2026-11-19 09:00:00',
            'decided_by' => User::factory()->create()->id, 'decided_at' => '2026-11-20 09:00:00',
        ] + $place);
    }

    /** @param array<string, mixed> $s */
    private function teacher(array $s, string $name, int $subject, int $role, array $place): void
    {
        $teacher = (int) DB::table(SchemaHelper::qualified('teachers', 'teachers'))->insertGetId([
            'employee_code' => 'T'.uniqid(), 'first_name' => 'م', 'last_name' => 'ع', 'full_name' => $name, 'status' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table(SchemaHelper::qualified('teachers', 'teaching_assignments'))->insert([
            'teacher_id' => $teacher, 'school_id' => $s['school'], 'academic_year_id' => $s['year'], 'subject_id' => $subject,
            'branch_id' => $s['branch'], 'role' => $role, 'status' => 1, 'effective_from' => '2026-01-01', 'created_at' => now(), 'updated_at' => now(),
        ] + $place);
    }

    private function viewer(int $school): User
    {
        $user = User::factory()->create();
        app(SecurityPermissionSeeder::class)->grantGradesViewer($user, $school);

        return $user;
    }

    /** @param array<string, mixed> $s */
    private function page(array $s, User $as, int $enrollment): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($as)->withSession(['current_school_id' => $s['school']])
            ->get("/exams/transcript/{$enrollment}?academic_year_id={$s['year']}");
    }

    #[Test]
    public function the_page_shows_place_marks_decision_exemptions_teachers_and_standing(): void
    {
        $s = $this->scene();
        $individual = $this->exemption($s, $s['physics'], ['enrollment_id' => $s['b']], 2, '70.00');
        $general = $this->exemption($s, $s['math'], ['class_id' => $s['class'], 'section_id' => $s['sectionA']], 1, null);
        $this->exemption($s, $s['math'], ['class_id' => $s['class'], 'section_id' => $s['sectionB']], 1, null); // another section: never shown
        $this->teacher($s, 'مدرس الرياضيات', $s['math'], 1, []);
        $this->teacher($s, 'مساعد الفيزياء', $s['physics'], 2, ['class_id' => $s['class'], 'section_id' => $s['sectionA']]);

        // a: 90 + 60 (with +5) → 75 · b: 40 failed + physics exempt at 70 → 55 · c: 75 + 75 → 75 · d (section B): 100 + 100.
        $this->addResult($s, $s['a'], $s['sectionA'], $s['math'], '90.00', 1);
        $this->addResult($s, $s['a'], $s['sectionA'], $s['physics'], '60.00', 1, '5.00');
        $this->addResult($s, $s['b'], $s['sectionA'], $s['math'], '40.00', 2);
        $this->addResult($s, $s['b'], $s['sectionA'], $s['physics'], '70.00', 3, '0.00', ['id' => $individual, 'method' => 2, 'score' => '70.00']);
        $this->addResult($s, $s['c'], $s['sectionA'], $s['math'], '75.00', 1);
        $this->addResult($s, $s['c'], $s['sectionA'], $s['physics'], '75.00', 1);
        $this->addResult($s, $s['d'], $s['sectionB'], $s['math'], '100.00', 1);
        $this->addResult($s, $s['d'], $s['sectionB'], $s['physics'], '100.00', 1);

        $viewer = $this->viewer($s['school']);
        $this->page($s, $viewer, $s['b'])->assertOk()->assertInertia(fn (Assert $page) => $page
            // Its own page; «إغلاق» goes back to «نتائج الطلاب».
            ->component('exams/student-result')
            ->where('backUrl', '/exams/transcript?academic_year_id='.$s['year'])
            ->where('result.student.school_name', 'Results')
            ->where('result.student.full_name', 'باسم')
            ->where('result.student.serial', 2)
            ->where('result.student.section_size', 3)
            ->where('result.student.branch_name', 'صناعي')
            ->has('result.subjects', 2)
            ->where('result.subjects.0.subject_name', 'رياضيات')
            ->where('result.subjects.0.teachers', ['مدرس الرياضيات'])
            ->where('result.subjects.0.status', 2)
            ->where('result.subjects.0.exemption', null)
            ->where('result.subjects.1.teachers', ['مساعد الفيزياء'])
            ->where('result.subjects.1.exemption.kind', 'individual')
            ->where('result.subjects.1.exemption.method', 2)
            ->where('result.summary.total', '110.00')
            ->where('result.summary.max_total', '200.00')
            ->where('result.summary.average', '55.00')
            ->where('result.summary.failed.0.subject_name', 'رياضيات')
            ->has('result.summary.failed', 1)
            ->where('result.summary.section_rank', 3)
            ->where('result.summary.section_ranked', 3)
            ->where('result.summary.class_rank', 4)
            ->where('result.summary.class_ranked', 4)
            ->has('result.exemptions.individual', 1)
            ->where('result.exemptions.individual.0.applied', true)
            ->has('result.exemptions.general', 1)
            ->where('result.exemptions.general.0.id', $general)
            ->where('result.exemptions.general.0.level', 'section')
            ->where('result.exemptions.general.0.applied', false));

        // Equal averages share a rank: a and c are both 75 → 1st in the section, 2nd in the class after d.
        $this->page($s, $viewer, $s['a'])->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('result.student.serial', 1)
            ->where('result.subjects.1.adjustment_total', '5.00')
            ->where('result.summary.average', '75.00')
            ->where('result.summary.section_rank', 1)
            ->where('result.summary.class_rank', 2)
            ->has('result.summary.failed', 0));

        // The list's filters come with the page and go back with «إغلاق» (only the list's own keys).
        $this->actingAs($viewer)->withSession(['current_school_id' => $s['school']])
            ->get("/exams/transcript/{$s['a']}?academic_year_id={$s['year']}&section_id={$s['sectionB']}&q=%D8%A3&evil=1")
            ->assertOk()->assertInertia(fn (Assert $page) => $page
                ->where('backUrl', '/exams/transcript?'.http_build_query(['academic_year_id' => (string) $s['year'], 'q' => 'أ', 'section_id' => (string) $s['sectionB']]))
                ->where('result.student.serial', 1));

        // «تحميل النتيجة»: a CSV of the same result (student, subjects with teacher, total, average, ranks).
        $csv = $this->actingAs($viewer)->withSession(['current_school_id' => $s['school']])
            ->get("/exams/transcript/{$s['b']}/export?academic_year_id={$s['year']}");
        $csv->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csv->headers->get('Content-Type'));
        $body = $csv->streamedContent();
        $this->assertStringContainsString('باسم', $body);
        $this->assertStringContainsString('1,رياضيات,40.00,100.00,راسب', str_replace('"', '', $body));
        $this->assertStringContainsString('مدرس الرياضيات', $body);
        $this->assertStringContainsString('110.00 / 200.00', $body);
        $this->assertStringContainsString('55.00%', $body);
        $this->assertStringContainsString('3 من 3', $body);
    }

    #[Test]
    public function a_student_without_results_still_opens_and_is_not_ranked(): void
    {
        $s = $this->scene();
        $this->page($s, $this->viewer($s['school']), $s['d'])->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('result.subjects', 0)
            ->where('result.summary.average', null)
            ->where('result.summary.section_rank', null)
            ->where('result.student.serial', 1)
            ->where('result.student.section_size', 1));
    }

    #[Test]
    public function a_period_shows_its_marks_totals_and_ranks_from_the_results_traces(): void
    {
        $s = $this->scene();
        // A trace as the calculator writes it: the root (the final mark) holds «الفصل الأول» and its month.
        $trace = fn (string $month, string $term, string $final): array => [
            ['id' => 2, 'title' => 'الشهر الأول', 'score' => $month, 'max' => '100.00', 'state' => 'ok', 'pass' => null, 'children' => []],
            ['id' => 1, 'title' => 'الفصل الأول', 'score' => $term, 'max' => '100.00', 'state' => 'ok', 'pass' => null, 'children' => [2]],
            ['id' => 9, 'title' => 'الدرجة النهائية', 'score' => $final, 'max' => '100.00', 'state' => 'ok', 'pass' => null, 'children' => [1]],
        ];
        $this->addResult($s, $s['a'], $s['sectionA'], $s['math'], '70.00', 1, '0.00', null, $trace('40.00', '70.00', '70.00'));
        $this->addResult($s, $s['a'], $s['sectionA'], $s['physics'], '80.00', 1, '0.00', null, $trace('90.00', '80.00', '80.00'));
        $this->addResult($s, $s['b'], $s['sectionA'], $s['math'], '60.00', 1, '0.00', null, $trace('95.00', '60.00', '60.00'));
        $this->addResult($s, $s['b'], $s['sectionA'], $s['physics'], '60.00', 1, '0.00', null, $trace('85.00', '60.00', '60.00'));
        $viewer = $this->viewer($s['school']);
        $url = "/exams/transcript/{$s['a']}?academic_year_id={$s['year']}";

        // The root is the final result: it is not offered; the periods come in tree order with their depth.
        $this->actingAs($viewer)->withSession(['current_school_id' => $s['school']])->get($url)->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('result.views', 1)
                ->where('result.views.0.key', 'final')
                ->where('result.periods', [
                    ['key' => 'الدرجة النهائية › الفصل الأول', 'label' => 'الفصل الأول', 'path' => 'الفصل الأول', 'level' => 0],
                    ['key' => 'الدرجة النهائية › الفصل الأول › الشهر الأول', 'label' => 'الشهر الأول', 'path' => 'الفصل الأول › الشهر الأول', 'level' => 1],
                ])
                ->where('result.subjects.0.marks.0.score', '70.00')
                ->where('result.summary.total', '150.00')
                ->where('result.summary.section_rank', 1));

        // «الشهر الأول» and the final result together (several views): a failed 40 (pass 50 of 100) and a 90 → total
        // 130, average 65, b (95 + 85) now first; the views come final first, whatever order they were asked in.
        $month = 'الدرجة النهائية › الفصل الأول › الشهر الأول';
        $this->actingAs($viewer)->withSession(['current_school_id' => $s['school']])
            ->get($url.'&period[]='.rawurlencode($month).'&period[]=final')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('result.views.0.key', 'final')
                ->where('result.views.1.key', $month)
                ->where('result.views.1.label', 'الشهر الأول')
                ->where('result.subjects.0.marks', [['score' => '70.00', 'max' => '100.00', 'status' => 1], ['score' => '40.00', 'max' => '100.00', 'status' => 2]])
                ->where('result.views.1.summary.total', '130.00')
                ->where('result.views.1.summary.average', '65.00')
                ->has('result.views.1.summary.failed', 1)
                ->where('result.views.1.summary.section_rank', 2)
                ->where('result.views.0.summary.total', '150.00')
                ->where('result.views.0.summary.section_rank', 1));

        // One period alone (`period=` also works); an unknown one falls back to the final result.
        $this->actingAs($viewer)->withSession(['current_school_id' => $s['school']])
            ->get($url.'&period='.rawurlencode($month))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('result.views', 1)->where('result.summary.total', '130.00'));
        $this->actingAs($viewer)->withSession(['current_school_id' => $s['school']])
            ->get($url.'&period[]=nothing')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('result.views.0.key', 'final')->where('result.summary.total', '150.00'));
    }

    #[Test]
    public function another_school_another_year_and_a_user_without_grades_view_are_refused(): void
    {
        $s = $this->scene();
        $otherYear = $this->createAcademicYear('AY-SR2');
        $viewer = $this->viewer($s['school']);
        $this->actingAs($viewer)->withSession(['current_school_id' => $s['school']])
            ->get("/exams/transcript/{$s['a']}?academic_year_id={$otherYear}")->assertNotFound();

        $other = $this->createSchool('SCH-SR-O', 'Other');
        $foreign = $this->viewer($other);
        $this->actingAs($foreign)->withSession(['current_school_id' => $other])
            ->get("/exams/transcript/{$s['a']}?academic_year_id={$s['year']}")->assertNotFound();

        $plain = User::factory()->create();
        $this->actingAs($plain)->withSession(['current_school_id' => $s['school']])
            ->get("/exams/transcript/{$s['a']}?academic_year_id={$s['year']}")->assertForbidden();
    }
}
