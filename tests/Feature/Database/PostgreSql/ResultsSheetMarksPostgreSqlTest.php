<?php

namespace Tests\Feature\Database\PostgreSql;

use App\Database\SchemaHelper;
use App\Models\User;
use Database\Seeders\SecurityPermissionSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\InteractsWithSecurity;
use Tests\Support\Database\PostgreSqlIntegrationTestCase;
use Tests\Support\Exams\SeedsApplicationExamGradeGraph;

/**
 * «النتائج» section sheet with the official marks (owner's request, 2026-11-30): the marks of the chosen exam, entry
 * and correction through the «الدرجات» commands and requests (nothing erased: a correction voids and inserts), and
 * «تاريخ الدرجة» from the grade versions and the correction reason.
 */
final class ResultsSheetMarksPostgreSqlTest extends PostgreSqlIntegrationTestCase
{
    use InteractsWithSecurity;
    use SeedsApplicationExamGradeGraph;

    /**
     * @return array{graph: array<string, mixed>, section_id: int}
     */
    private function sheetGraph(): array
    {
        $schoolId = $this->createSchool('SCH-RS-M', 'Results sheet marks');
        $yearId = $this->createAcademicYear();
        $graph = $this->seedExamGradeGraph($schoolId, $yearId, 'RS');
        $this->markSessionInProgressForGradeEntry($graph['session_id']);
        $sectionId = (int) DB::table(SchemaHelper::qualified('enrollment', 'enrollments'))->where('id', $graph['enrollment_id'])->value('section_id');

        return ['graph' => $graph, 'section_id' => $sectionId];
    }

    private function actingAsSheetManager(int $schoolId): User
    {
        $user = User::factory()->create();
        $seeder = app(SecurityPermissionSeeder::class);
        // Every role before the first request (permissions are cached per user).
        $seeder->grantResultsViewer($user, $schoolId);
        $seeder->grantEnrollmentViewer($user, $schoolId);
        $this->actingAsGradesManagerForSchool($schoolId, $user);

        return $user;
    }

    #[Test]
    public function a_grades_manager_enters_corrects_and_reads_the_history_of_a_mark_from_the_sheet(): void
    {
        ['graph' => $g, 'section_id' => $sectionId] = $this->sheetGraph();
        $this->actingAsSheetManager($g['school_id']);
        $url = '/results/sheet?section_id='.$sectionId;

        $this->get($url)
            ->assertSuccessful()
            ->assertInertia(fn ($page) => $page
                ->component('results/sheet')
                ->where('exam_id', $g['exam_id'])
                ->where('can_view_grades', true)
                ->where('can_enter_grades', true)
                ->has('marks', 1)
                ->where('marks.0.exam_enrollment_id', $g['exam_enrollment_id'])
                ->where('marks.0.grade_id', null));

        // Enter: the official command, back to the sheet.
        $this->from($url)
            ->withHeader('X-Idempotency-Key', (string) Str::uuid())
            ->post('/results/sheet/marks', ['exam_enrollment_id' => $g['exam_enrollment_id'], 'score' => 77, 'is_absent' => false])
            ->assertRedirect($url);
        $first = DB::table(SchemaHelper::qualified('exams', 'student_grades'))
            ->where('exam_enrollment_id', $g['exam_enrollment_id'])->where('is_current', true)->first();
        $this->assertNotNull($first);
        $this->assertSame(77.0, (float) $first->score);

        // Correct: void + new mark with a reason; the first stays, voided.
        $this->from($url)
            ->withHeader('X-Idempotency-Key', (string) Str::uuid())
            ->post('/results/sheet/marks/'.$first->id.'/correct', [
                'academic_year_id' => $g['year_id'],
                'score' => 80,
                'is_absent' => false,
                'reason' => 'خطأ في الجمع',
            ])
            ->assertRedirect($url);
        $versions = DB::table(SchemaHelper::qualified('exams', 'student_grades'))
            ->where('exam_enrollment_id', $g['exam_enrollment_id'])->orderBy('id')->get();
        $this->assertCount(2, $versions);
        $this->assertFalse((bool) $versions[0]->is_current);
        $this->assertSame(80.0, (float) $versions[1]->score);

        // «تاريخ الدرجة»: both versions, the first ended by the correction with its reason.
        $this->get($url.'&history='.$g['exam_enrollment_id'])
            ->assertSuccessful()
            ->assertInertia(fn ($page) => $page
                ->where('marks.0.score', '80.00')
                ->has('history.versions', 2)
                ->where('history.versions.0.is_current', false)
                ->where('history.versions.1.is_current', true)
                ->where('history.reasons.'.$first->id.'.kind', 'corrected')
                ->where('history.reasons.'.$first->id.'.reason', 'خطأ في الجمع'));
    }

    #[Test]
    public function without_the_grades_rights_the_sheet_shows_no_marks_and_refuses_entry(): void
    {
        ['graph' => $g, 'section_id' => $sectionId] = $this->sheetGraph();
        $user = User::factory()->create();
        app(SecurityPermissionSeeder::class)->grantEnrollmentViewer($user, $g['school_id']);
        $this->actingAsResultsViewerForSchool($g['school_id'], $user);

        $this->get('/results/sheet?section_id='.$sectionId)
            ->assertSuccessful()
            ->assertInertia(fn ($page) => $page
                ->where('can_view_grades', false)
                ->where('can_enter_grades', false)
                ->where('marks', [])
                ->where('exams', []));

        $this->withHeader('X-Idempotency-Key', (string) Str::uuid())
            ->post('/results/sheet/marks', ['exam_enrollment_id' => $g['exam_enrollment_id'], 'score' => 50, 'is_absent' => false])
            ->assertForbidden();
        $this->assertSame(0, DB::table(SchemaHelper::qualified('exams', 'student_grades'))->where('exam_enrollment_id', $g['exam_enrollment_id'])->count());
    }
}
