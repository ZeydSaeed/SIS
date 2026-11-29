<?php

namespace Tests\Feature\Database\PostgreSql;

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
                ->where('links.teacher', route('grades.enter'))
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
}
