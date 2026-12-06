<?php

namespace Tests\Feature\Database\PostgreSql;

use App\Models\User;
use Database\Seeders\SecurityPermissionSeeder;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\InteractsWithSecurity;
use Tests\Support\Database\PostgreSqlIntegrationTestCase;

final class PhaseUiResTermResultsPagePostgreSqlTest extends PostgreSqlIntegrationTestCase
{
    use InteractsWithSecurity;

    #[Test]
    public function guest_is_redirected_from_results_list(): void
    {
        $this->get('/results')->assertRedirect('/login');
    }

    #[Test]
    public function results_viewer_can_view_results_list(): void
    {
        $schoolId = $this->createSchool('SCH-RES-UI', 'Results UI');
        $this->createAcademicYear();
        $this->actingAsResultsViewerForSchool($schoolId);

        $this->get('/results')
            ->assertSuccessful()
            ->assertInertia(fn ($page) => $page
                // The «النتائج» board (2026-11-28): layout only — no results data on the page.
                ->component('results/index')
                ->missing('results')
                ->missing('filters'));
    }

    #[Test]
    public function results_viewer_opens_the_entry_window_page_with_the_school_structure_only(): void
    {
        $this->get('/results/entry-window')->assertRedirect('/login');

        $schoolId = $this->createSchool('SCH-RES-EW', 'Results entry window');
        $this->createAcademicYear();
        $this->actingAsResultsViewerForSchool($schoolId);

        // «إدخال الدرجات / إعلان النتائج للطلبة» (2026-11-28): the school's الفرع · الاختصاص · الصف · الشعبة only —
        // no grades, students or results are sent.
        $this->get('/results/entry-window')
            ->assertSuccessful()
            ->assertInertia(fn ($page) => $page
                ->component('results/entry-window')
                ->has('structure.branches')
                ->has('structure.departments')
                ->has('structure.classes')
                ->has('structure.sections')
                ->has('filters.academic_year_id')
                ->missing('results')
                ->missing('students'));
    }

    #[Test]
    public function results_viewer_opens_the_sign_in_links_page_with_the_three_links_only(): void
    {
        $this->get('/results/links')->assertRedirect('/login');

        $schoolId = $this->createSchool('SCH-RES-LN', 'Results links');
        $this->createAcademicYear();
        $this->actingAsResultsViewerForSchool($schoolId);

        // «روابط الدخول للمدرسين والطلاب» (2026-11-29): the teachers', students' and administration's addresses only.
        $this->get('/results/links')
            ->assertSuccessful()
            ->assertInertia(fn ($page) => $page
                ->component('results/links')
                // DEC-077 (2026-12-06): the teachers enter on «النتائج» (the gradebook's source); no assignments = no personal links.
                ->where('links.teacher', route('results.sheet'))
                ->where('personal', [])
                ->where('links.student', route('portal.results'))
                ->where('links.admin', route('results.index'))
                ->missing('results')
                ->missing('students'));
    }

    #[Test]
    public function results_viewer_opens_the_teacher_access_page_without_any_data(): void
    {
        $this->get('/results/teacher-access')->assertRedirect('/login');

        $schoolId = $this->createSchool('SCH-RES-TA', 'Results teacher access');
        $this->createAcademicYear();
        $this->actingAsResultsViewerForSchool($schoolId);

        // «صلاحيات المدرسين» (2026-11-29): the cyber_security teachers tab's layout — no teachers, grades or results.
        $this->get('/results/teacher-access')
            ->assertSuccessful()
            ->assertInertia(fn ($page) => $page
                ->component('results/teacher-access')
                ->missing('teachers')
                ->missing('results')
                ->missing('students'));
    }

    #[Test]
    public function results_viewer_opens_the_student_view_page_without_any_data(): void
    {
        $this->get('/results/student-view')->assertRedirect('/login');

        $schoolId = $this->createSchool('SCH-RES-SV', 'Results student view');
        $this->createAcademicYear();
        $this->actingAsResultsViewerForSchool($schoolId);

        // «ما يراه الطالب في النتيجة» (2026-11-29): the cyber_security students tab's layout — no students or results.
        $this->get('/results/student-view')
            ->assertSuccessful()
            ->assertInertia(fn ($page) => $page
                ->component('results/student-view')
                ->missing('students')
                ->missing('results')
                ->missing('appeals'));
    }

    #[Test]
    public function results_viewer_opens_the_appeals_page_without_any_data(): void
    {
        $this->get('/results/appeals')->assertRedirect('/login');

        $schoolId = $this->createSchool('SCH-RES-AP', 'Results appeals');
        $this->createAcademicYear();
        $this->actingAsResultsViewerForSchool($schoolId);

        // «اعتراضات الطلاب» (2026-11-29): the cyber_security appeals tab's layout — no appeals, students or results.
        $this->get('/results/appeals')
            ->assertSuccessful()
            ->assertInertia(fn ($page) => $page
                ->component('results/appeals')
                ->missing('appeals')
                ->missing('students')
                ->missing('results'));
    }

    #[Test]
    public function results_viewer_opens_the_card_settings_page_without_any_data(): void
    {
        $this->get('/results/card-settings')->assertRedirect('/login');

        $schoolId = $this->createSchool('SCH-RES-CS', 'Results card settings');
        $this->createAcademicYear();
        $this->actingAsResultsViewerForSchool($schoolId);

        // «إعدادات نتائج الطلبة» (2026-11-29): the cyber_security result card tab's layout — no students or results.
        $this->get('/results/card-settings')
            ->assertSuccessful()
            ->assertInertia(fn ($page) => $page
                ->component('results/card-settings')
                ->missing('settings')
                ->missing('students')
                ->missing('results'));
    }

    #[Test]
    public function results_viewer_opens_the_teacher_view_page_without_any_data(): void
    {
        $this->get('/results/teacher-view')->assertRedirect('/login');

        $schoolId = $this->createSchool('SCH-RES-TV', 'Results teacher view');
        $this->createAcademicYear();
        $this->actingAsResultsViewerForSchool($schoolId);

        // «ما يراه المدرسون من نتائج طلابهم» (2026-11-29): the cyber_security tab's layout — no teachers or results.
        $this->get('/results/teacher-view')
            ->assertSuccessful()
            ->assertInertia(fn ($page) => $page
                ->component('results/teacher-view')
                ->missing('teachers')
                ->missing('students')
                ->missing('results'));
    }

    #[Test]
    public function the_entry_progress_page_shows_the_classes_sections_and_counts_without_marks(): void
    {
        $this->get('/results/entry-progress')->assertRedirect('/login');

        $schoolId = $this->createSchool('SCH-RES-EP', 'Results entry progress');
        $this->createAcademicYear();
        $this->actingAsResultsViewerForSchool($schoolId);

        // «نسب إنجاز إدخال الدرجات» (2026-11-29): classes and section counts; no teachers without `viewTeachers`; no marks.
        $this->get('/results/entry-progress')
            ->assertSuccessful()
            ->assertInertia(fn ($page) => $page
                ->component('results/entry-progress')
                ->has('stages')
                ->where('can_view_teachers', false)
                ->has('filters.academic_year_id')
                ->missing('grades')
                ->missing('results'));
    }

    #[Test]
    public function the_results_sheet_page_sends_sections_without_marks_and_names_only_to_who_may_view_enrollments(): void
    {
        $this->get('/results/sheet')->assertRedirect('/login');

        $schoolId = $this->createSchool('SCH-RES-SH', 'Results sheet');
        $this->createAcademicYear();
        $this->actingAsResultsViewerForSchool($schoolId);

        // «النتائج» (2026-11-29): no names without the enrollment right; since 2026-11-30 the official marks are on the
        // sheet, but only for who may view grades (a results viewer alone sees none — ResultsSheetMarksPostgreSqlTest).
        $this->get('/results/sheet')
            ->assertSuccessful()
            ->assertInertia(fn ($page) => $page
                ->component('results/sheet')
                ->has('places')
                ->has('subjects')
                ->where('students', [])
                ->where('can_view_students', false)
                ->where('marks', [])
                ->where('can_view_grades', false)
                ->missing('results'));
    }

    #[Test]
    public function the_academic_reports_page_sends_the_structure_without_marks_or_names(): void
    {
        $this->get('/results/reports')->assertRedirect('/login');

        $schoolId = $this->createSchool('SCH-RES-RP', 'Results reports');
        $this->createAcademicYear();
        $this->actingAsResultsViewerForSchool($schoolId);

        // «التقارير الأكاديمية» (2026-11-30): classes, sections, counts; no teachers without `viewTeachers`; no marks, no students.
        $this->get('/results/reports')
            ->assertSuccessful()
            ->assertInertia(fn ($page) => $page
                ->component('results/reports')
                ->has('stages')
                ->where('teachers', [])
                ->where('can_view_teachers', false)
                ->has('generated_at')
                ->missing('students')
                ->missing('marks')
                ->missing('results'));
    }

    #[Test]
    public function the_teacher_permissions_page_lists_the_schools_teachers_only_to_who_may_view_them(): void
    {
        $this->get('/results/teacher-permissions')->assertRedirect('/login');

        $schoolId = $this->createSchool('SCH-RES-TP', 'Results teacher permissions');
        $otherSchool = $this->createSchool('SCH-RES-TP2', 'Other school');
        $yearId = $this->createAcademicYear();
        $teacher = function (string $code, int $school, int $status = 1) use ($yearId): void {
            $id = (int) DB::table('teachers.teachers')->insertGetId(['employee_code' => $code, 'first_name' => 'T', 'last_name' => $code, 'full_name' => 'T '.$code, 'status' => $status]);
            DB::table('teachers.teacher_schools')->insert(['teacher_id' => $id, 'school_id' => $school, 'academic_year_id' => $yearId, 'is_primary' => true]);
        };
        $teacher('TP-1', $schoolId);
        $teacher('TP-2', $schoolId, 2);
        $teacher('TP-X', $otherSchool);

        // A results viewer who may not view the teachers: the page opens, without any teacher.
        $this->actingAsResultsViewerForSchool($schoolId);
        $this->get('/results/teacher-permissions')
            ->assertSuccessful()
            ->assertInertia(fn ($page) => $page
                ->component('results/teacher-permissions')
                ->where('can_view_teachers', false)
                ->has('teachers', 0));

        // Who may view the teachers too: this school's teachers only, with a name, a status and their places.
        $viewer = User::factory()->create();
        app(SecurityPermissionSeeder::class)->grantResultsViewer($viewer, $schoolId);
        $this->actingAsTeachersViewerForSchool($schoolId, $viewer);
        $this->get('/results/teacher-permissions')
            ->assertSuccessful()
            ->assertInertia(fn ($page) => $page
                ->where('can_view_teachers', true)
                ->has('teachers', 2)
                ->where('teachers.0.name', 'T TP-1')
                ->where('teachers.0.active', true)
                ->where('teachers.1.active', false)
                ->has('teachers.0', fn ($row) => $row->hasAll(['id', 'name', 'active', 'sections']))
                ->missing('results'));
    }
}
