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

    /** The graph's term and mark type (its exam's). */
    private function termAndType(array $g): array
    {
        $exam = DB::table(SchemaHelper::qualified('exams', 'exams'))->where('id', $g['exam_id'])->first(['term_id', 'exam_type_id']);

        return ['term_id' => (int) $exam->term_id, 'exam_type_id' => (int) $exam->exam_type_id];
    }

    /** A direct mark (DEC-061): the student, the subject, the term and the mark type — no seat, no exam. */
    private function direct(array $g, int $subjectId, int|string|null $score, array $termType): array
    {
        return [
            'academic_year_id' => $g['year_id'],
            'term_id' => $termType['term_id'],
            'exam_type_id' => $termType['exam_type_id'],
            'enrollment_id' => $g['enrollment_id'],
            'subject_id' => $subjectId,
            'score' => $score,
            'is_absent' => false,
        ];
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
        $tt = $this->termAndType($g);
        $url = '/results/sheet?section_id='.$sectionId.'&term_id='.$tt['term_id'].'&exam_type_id='.$tt['exam_type_id'];

        $this->get($url)
            ->assertSuccessful()
            ->assertInertia(fn ($page) => $page
                ->component('results/sheet')
                ->where('term_id', $tt['term_id'])
                ->where('exam_type_id', $tt['exam_type_id'])
                ->where('exam_id', $g['exam_id'])
                ->where('can_view_grades', true)
                ->where('can_enter_grades', true)
                ->has('marks', 1)
                ->where('marks.0.exam_enrollment_id', $g['exam_enrollment_id'])
                ->where('marks.0.grade_id', null));

        // Enter: the official command, back to the sheet.
        $this->from($url)
            ->withHeader('X-Idempotency-Key', (string) Str::uuid())
            ->post('/results/sheet/marks', $this->direct($g, $g['subject_id'], 77, $tt))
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
                ->where('exam_id', null));

        $this->withHeader('X-Idempotency-Key', (string) Str::uuid())
            ->post('/results/sheet/marks', $this->direct($g, $g['subject_id'], 50, $this->termAndType($g)))
            ->assertForbidden();
        $this->assertSame(0, DB::table(SchemaHelper::qualified('exams', 'student_grades'))->where('exam_enrollment_id', $g['exam_enrollment_id'])->count());
    }

    #[Test]
    public function a_mark_is_entered_directly_without_any_exam_the_seat_is_made_behind_it(): void
    {
        ['graph' => $g, 'section_id' => $sectionId] = $this->sheetGraph();
        $this->actingAsSheetManager($g['school_id']);
        $tt = $this->termAndType($g);
        // A subject with no session at all, and a mark type with no exam in the term.
        $subjectId = (int) DB::table(SchemaHelper::qualified('curriculum', 'subjects'))->insertGetId([
            'code' => 'DIR'.substr(uniqid(), -4), 'name' => 'Direct subject', 'subject_type' => 1, 'status' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $typeId = (int) DB::table(SchemaHelper::qualified('exams', 'exam_types'))->insertGetId([
            'school_id' => $g['school_id'], 'code' => 'FIN'.substr(uniqid(), -4), 'name' => 'Final', 'weight_percentage' => 60,
        ]);

        // Same exam (term + type), new subject: a session is made and opened, the student seated, the mark entered.
        $this->withHeader('X-Idempotency-Key', (string) Str::uuid())
            ->post('/results/sheet/marks', $this->direct($g, $subjectId, 64, $tt))
            ->assertRedirect();
        $session = DB::table(SchemaHelper::qualified('exams', 'exam_sessions'))
            ->where('exam_id', $g['exam_id'])->where('subject_id', $subjectId)->first();
        $this->assertNotNull($session);
        $this->assertSame(2, (int) $session->status); // InProgress
        $seat = DB::table(SchemaHelper::qualified('exams', 'exam_enrollments'))
            ->where('exam_session_id', $session->id)->where('enrollment_id', $g['enrollment_id'])->value('id');
        $this->assertSame(64.0, (float) DB::table(SchemaHelper::qualified('exams', 'student_grades'))
            ->where('exam_enrollment_id', $seat)->where('is_current', true)->value('score'));

        // A new mark type: the term's exam «Final — <term>» is made too (once), with the session and the seat.
        $other = ['term_id' => $tt['term_id'], 'exam_type_id' => $typeId];
        $this->withHeader('X-Idempotency-Key', (string) Str::uuid())
            ->post('/results/sheet/marks', $this->direct($g, $subjectId, 55, $other))
            ->assertRedirect();
        $exams = DB::table(SchemaHelper::qualified('exams', 'exams'))
            ->where('term_id', $tt['term_id'])->where('exam_type_id', $typeId)->get(['id', 'name']);
        $this->assertCount(1, $exams);
        $this->assertStringStartsWith('Final — ', (string) $exams[0]->name);

        $this->get('/results/sheet?section_id='.$sectionId.'&term_id='.$tt['term_id'].'&exam_type_id='.$typeId)
            ->assertSuccessful()
            ->assertInertia(fn ($page) => $page
                ->where('exam_id', (int) $exams[0]->id)
                ->has('marks', 1)
                ->where('marks.0.score', '55.00'));
    }

    #[Test]
    public function the_entry_window_lists_only_the_places_that_hold_students(): void
    {
        ['graph' => $g, 'section_id' => $sectionId] = $this->sheetGraph();
        $this->actingAsSheetManager($g['school_id']);
        $branch = fn (string $code) => (int) DB::table(SchemaHelper::qualified('organization', 'branches'))->insertGetId([
            'school_id' => $g['school_id'], 'code' => $code, 'name' => $code, 'status' => 1,
        ]);
        $department = fn (int $branchId, string $code) => (int) DB::table(SchemaHelper::qualified('organization', 'departments'))->insertGetId([
            'school_id' => $g['school_id'], 'branch_id' => $branchId, 'code' => $code, 'name' => $code, 'department_type' => 1, 'status' => 1,
        ]);
        $used = $branch('BR-USED');
        $usedDepartment = $department($used, 'DEP-USED');
        $department($used, 'DEP-EMPTY');
        $department($branch('BR-EMPTY'), 'DEP-ELSE');
        DB::table(SchemaHelper::qualified('enrollment', 'enrollments'))->where('id', $g['enrollment_id'])
            ->update(['branch_id' => $used, 'department_id' => $usedDepartment]);

        // Owner's request (2026-11-30): no made-up branch × specialization × grade × section rows — only where students are.
        $this->get('/results/entry-window')
            ->assertSuccessful()
            ->assertInertia(fn ($page) => $page
                ->component('results/entry-window')
                ->where('structure.places', [['branch_id' => $used, 'department_id' => $usedDepartment, 'section_id' => $sectionId]]));
    }

    #[Test]
    public function the_sheet_columns_follow_the_class_curriculum_order(): void
    {
        ['graph' => $g, 'section_id' => $sectionId] = $this->sheetGraph();
        $this->actingAsSheetManager($g['school_id']);
        $tt = $this->termAndType($g);
        $classId = (int) DB::table(SchemaHelper::qualified('enrollment', 'sections'))->where('id', $sectionId)->value('class_id');
        $gradeLevelId = (int) DB::table(SchemaHelper::qualified('enrollment', 'classes'))->where('id', $classId)->value('grade_level_id');
        $subject = fn (string $name) => (int) DB::table(SchemaHelper::qualified('curriculum', 'subjects'))->insertGetId([
            'code' => 'ORD'.substr(uniqid(), -5), 'name' => $name, 'subject_type' => 1, 'status' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        // Alphabetically «ب…» comes before «ي…»; the curriculum puts «ي…» first.
        $first = $subject('يسبق في المنهج');
        $second = $subject('بعده في المنهج');
        $curriculumId = (int) DB::table(SchemaHelper::qualified('curriculum', 'curricula'))->insertGetId([
            'school_id' => $g['school_id'], 'academic_year_id' => $g['year_id'], 'grade_level_id' => $gradeLevelId,
            'class_id' => $classId, 'name' => 'Order', 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ([$first => 0, $second => 1] as $subjectId => $position) {
            DB::table(SchemaHelper::qualified('curriculum', 'curriculum_subjects'))->insert([
                'curriculum_id' => $curriculumId, 'subject_id' => $subjectId, 'subject_order' => $position, 'status' => 1,
            ]);
        }
        foreach ([$second, $first] as $subjectId) {
            $this->withHeader('X-Idempotency-Key', (string) Str::uuid())
                ->post('/results/sheet/marks', $this->direct($g, $subjectId, 70, $tt))
                ->assertRedirect();
        }

        // Owner's request (2026-12-01): the columns follow the curriculum; a subject outside it comes after, by name.
        $this->get('/results/sheet?section_id='.$sectionId.'&term_id='.$tt['term_id'].'&exam_type_id='.$tt['exam_type_id'])
            ->assertSuccessful()
            ->assertInertia(fn ($page) => $page
                ->where('subjects.0.id', $first)
                ->where('subjects.1.id', $second)
                ->where('subjects.2.id', $g['subject_id']));
    }

    #[Test]
    public function the_sheet_shows_a_subject_across_the_mark_types_and_the_sums_per_teacher_and_place(): void
    {
        ['graph' => $g, 'section_id' => $sectionId] = $this->sheetGraph();
        $this->actingAsSheetManager($g['school_id']);
        $tt = $this->termAndType($g);
        $second = (int) DB::table(SchemaHelper::qualified('exams', 'exam_types'))->insertGetId([
            'school_id' => $g['school_id'], 'code' => 'M2'.substr(uniqid(), -4), 'name' => 'Month 2', 'weight_percentage' => 50,
        ]);
        foreach ([[$tt['exam_type_id'], 80], [$second, 40]] as [$typeId, $score]) {
            $this->withHeader('X-Idempotency-Key', (string) Str::uuid())
                ->post('/results/sheet/marks', $this->direct($g, $g['subject_id'], $score, ['term_id' => $tt['term_id'], 'exam_type_id' => $typeId]))
                ->assertRedirect();
        }
        $base = '/results/sheet?section_id='.$sectionId.'&term_id='.$tt['term_id'];

        // The side card: each mark type with its marks; «كل الامتحانات» (0) on «حسب الامتحان» shows every type.
        $this->get($base.'&exam_type_id=0')
            ->assertSuccessful()
            ->assertInertia(fn ($page) => $page
                ->where('view', 'all')
                ->where('exam_type_id', null)
                ->has('marks', 2)
                ->where('type_counts', fn ($counts) => collect($counts)->pluck('count', 'id')->all() === [$tt['exam_type_id'] => 1, $second => 1]
                    || collect($counts)->pluck('count', 'id')->sortKeys()->all() === collect([$tt['exam_type_id'] => 1, $second => 1])->sortKeys()->all()));

        // «حسب المادة»: one subject, its marks in both types.
        $this->get($base.'&exam_type_id=0&view=subject&subject_id='.$g['subject_id'])
            ->assertSuccessful()
            ->assertInertia(fn ($page) => $page
                ->where('view', 'subject')
                ->where('subject_id', $g['subject_id'])
                ->has('marks', 2));

        // «حسب الفرع والصف والشعبة»: the sums per type (one mark each: 80 passes, 40 fails at the pass mark 50).
        $this->get($base.'&exam_type_id=0&view=place')
            ->assertSuccessful()
            ->assertInertia(fn ($page) => $page
                ->where('view', 'place')
                ->where('marks', [])
                ->has('summary', 2)
                ->has('place_students', 1)
                ->where('place_students.0.students', 1)
                ->where('summary', fn ($rows) => collect($rows)->sum('entered') === 2 && collect($rows)->sum('passed') === 1));
    }
}
