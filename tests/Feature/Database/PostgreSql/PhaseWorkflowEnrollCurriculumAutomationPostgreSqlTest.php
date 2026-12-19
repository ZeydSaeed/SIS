<?php

namespace Tests\Feature\Database\PostgreSql;

use App\Application\Enrollment\Commands\ApplyCurriculumToEnrollmentHandler;
use App\Database\SchemaHelper;
use App\Domain\Enrollment\Contracts\EnrollmentCurriculumPort;
use App\Infrastructure\Jobs\ApplyCurriculumToEnrollmentsJob;
use App\Infrastructure\Jobs\ProcessOutboxJob;
use App\Infrastructure\Persistence\Outbox\EloquentOutboxRepository;
use App\Models\User;
use App\Security\Context\SchoolContextScope;
use Database\Seeders\SecurityPermissionSeeder;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\InteractsWithSecurity;
use Tests\Support\Database\PostgreSqlIntegrationTestCase;

/**
 * Phase 2 workflow automation:
 * - bulk enrollment runs as one server call with per-student outcome (flash.bulkEnroll);
 * - a new enrollment receives its governing curriculum's required subjects via the outbox;
 * - "apply curriculum" adds missing required subjects without reviving deactivated links.
 */
final class PhaseWorkflowEnrollCurriculumAutomationPostgreSqlTest extends PostgreSqlIntegrationTestCase
{
    use InteractsWithSecurity;

    #[Test]
    public function bulk_enrollment_reports_per_student_outcome_and_outbox_assigns_curriculum_subjects(): void
    {
        $schoolId = $this->createSchool('SCH-WFA1', 'WFA1 School');
        $yearId = $this->createAcademicYear('AY-WFA1');
        $class = $this->createClassForSchool($schoolId, $yearId);
        $section = $this->createSectionForClass((int) $class->id);
        $required = $this->createSubject('REQ-WFA1');
        $this->createCurriculumWithSubjects($schoolId, $yearId, (int) $class->grade_level_id, [$required]);

        $first = $this->createStudentForSchool($schoolId);
        $second = $this->createStudentForSchool($schoolId);
        $alreadyEnrolled = $this->createStudentForSchool($schoolId);
        $this->createActiveEnrollmentForSchool($schoolId, $yearId, $alreadyEnrolled);

        $this->actingAsEnrollmentManagerWeb(null, $schoolId);
        $this->post('/enrollments/bulk', [
            'student_ids' => [$first->id, $second->id, $alreadyEnrolled->id],
            'academic_year_id' => $yearId,
            'class_id' => $class->id,
            'section_id' => $section->id,
            'effective_from' => '2026-09-01',
        ], ['X-Idempotency-Key' => 'wfa1-bulk'])
            ->assertRedirect()
            ->assertSessionHas('bulkEnroll', [
                'enrolled' => [(int) $first->id, (int) $second->id],
                'skipped' => [['student_id' => (int) $alreadyEnrolled->id, 'error_code' => 'enrollment.already_enrolled']],
            ]);

        (new ProcessOutboxJob)->handle(app(EloquentOutboxRepository::class));

        foreach ([$first, $second] as $student) {
            $enrollmentId = $this->activeEnrollmentId($schoolId, (int) $student->id, $yearId);
            $this->assertDatabaseHas(SchemaHelper::qualified('enrollment', 'enrollment_subjects'), [
                'enrollment_id' => $enrollmentId,
                'subject_id' => $required,
                'status' => 1,
                'is_elective' => false,
            ]);
        }
    }

    #[Test]
    public function apply_curriculum_adds_missing_required_subjects_but_keeps_deactivated_links(): void
    {
        $schoolId = $this->createSchool('SCH-WFA2', 'WFA2 School');
        $yearId = $this->createAcademicYear('AY-WFA2');
        $student = $this->createStudentForSchool($schoolId);
        $enrollment = $this->createActiveEnrollmentForSchool($schoolId, $yearId, $student);
        $gradeLevelId = (int) DB::table(SchemaHelper::qualified('enrollment', 'classes'))
            ->where('id', $enrollment->class_id)
            ->value('grade_level_id');

        $kept = $this->createSubject('KEEP-WFA2');
        $added = $this->createSubject('ADD-WFA2');
        $curriculumId = $this->createCurriculumWithSubjects($schoolId, $yearId, $gradeLevelId, [$kept, $added]);

        // Staff deliberately deactivated "kept" for this enrollment earlier.
        DB::statement("SELECT set_config('app.current_school_id', ?, true)", [(string) $schoolId]);
        DB::table(SchemaHelper::qualified('enrollment', 'enrollment_subjects'))->insert([
            'enrollment_id' => $enrollment->id,
            'subject_id' => $kept,
            'is_elective' => false,
            'status' => 2,
            'created_at' => now(),
        ]);

        $this->actingAsEnrollmentManagerWeb(null, $schoolId);
        $this->post('/curriculum/curricula/'.$curriculumId.'/apply-to-enrollments')
            ->assertRedirect()
            ->assertSessionHas('success', 'flash.curriculum.appliedToEnrollmentsQueued');

        $this->assertDatabaseHas(SchemaHelper::qualified('enrollment', 'enrollment_subjects'), [
            'enrollment_id' => $enrollment->id,
            'subject_id' => $added,
            'status' => 1,
        ]);
        $this->assertDatabaseHas(SchemaHelper::qualified('enrollment', 'enrollment_subjects'), [
            'enrollment_id' => $enrollment->id,
            'subject_id' => $kept,
            'status' => 2,
        ]);
    }

    #[Test]
    public function a_subject_added_to_a_curriculum_reaches_its_enrolled_students_without_the_button(): void
    {
        // Owner, 2026-12-19: «تطبيق المنهج على الطلاب» left the page — every change of the curriculum applies it.
        $schoolId = $this->createSchool('SCH-WFA4', 'WFA4 School');
        $yearId = $this->createAcademicYear('AY-WFA4');
        $student = $this->createStudentForSchool($schoolId);
        $enrollment = $this->createActiveEnrollmentForSchool($schoolId, $yearId, $student);
        $gradeLevelId = (int) DB::table(SchemaHelper::qualified('enrollment', 'classes'))
            ->where('id', $enrollment->class_id)
            ->value('grade_level_id');
        $first = $this->createSubject('FIRST-WFA4');
        $added = $this->createSubject('ADDED-WFA4');
        $curriculumId = $this->createCurriculumWithSubjects($schoolId, $yearId, $gradeLevelId, [$first]);

        $manager = User::factory()->create();
        app(SecurityPermissionSeeder::class)->grantCurriculumManager($manager, $schoolId);
        $this->actingAs($manager);
        $this->withSession(['current_school_id' => $schoolId]);

        $this->from('/curriculum/curricula/'.$curriculumId)->withHeader('X-Idempotency-Key', 'wfa4-link')
            ->post('/curriculum/curricula/'.$curriculumId.'/subjects', ['subject_id' => $added, 'theory_hours' => 2, 'is_required' => true])
            ->assertSessionHas('success', 'flash.curriculum.subjectLinked');

        foreach ([$first, $added] as $subjectId) {
            $this->assertDatabaseHas(SchemaHelper::qualified('enrollment', 'enrollment_subjects'), [
                'enrollment_id' => $enrollment->id,
                'subject_id' => $subjectId,
                'status' => 1,
                'is_elective' => false,
            ]);
        }

        // «المواد المسندة» of the ticked students (one read); another school's student comes back empty.
        $otherSchool = $this->createSchool('SCH-WFA4B', 'WFA4B School');
        $otherEnrollment = $this->createActiveEnrollmentForSchool($otherSchool, $this->createAcademicYear('AY-WFA4B'), $this->createStudentForSchool($otherSchool));
        DB::statement("SELECT set_config('app.current_school_id', ?, true)", [(string) $otherSchool]);
        DB::table(SchemaHelper::qualified('enrollment', 'enrollment_subjects'))->insert([
            'enrollment_id' => $otherEnrollment->id, 'subject_id' => $first, 'is_elective' => false, 'status' => 1, 'created_at' => now(),
        ]);
        $this->withSession(['current_school_id' => $schoolId])
            ->get('/curriculum/curricula/'.$curriculumId.'?tab=students&subjects_for='.$enrollment->id.','.$otherEnrollment->id)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('studentSubjects.'.$enrollment->id, 2)
                ->has('studentSubjects.'.$otherEnrollment->id, 0));

        // «إلغاء» from the window: the link is ended by status (never deleted), and re-applying the curriculum keeps it so.
        DB::statement("SELECT set_config('app.current_school_id', ?, true)", [(string) $schoolId]);
        $linkId = (int) DB::table(SchemaHelper::qualified('enrollment', 'enrollment_subjects'))
            ->where('enrollment_id', $enrollment->id)->where('subject_id', $added)->value('id');
        $enrollmentManager = User::factory()->create();
        app(SecurityPermissionSeeder::class)->grantEnrollmentManager($enrollmentManager, $schoolId);
        $this->actingAs($enrollmentManager)->withSession(['current_school_id' => $schoolId])
            ->from('/curriculum/curricula/'.$curriculumId)->withHeader('X-Idempotency-Key', 'wfa4-cancel')
            ->post('/curriculum/enrollment-subjects/'.$linkId.'/deactivate')
            ->assertSessionHas('success', 'flash.curriculum.enrollmentSubjectDeactivated');
        $this->assertDatabaseHas(SchemaHelper::qualified('enrollment', 'enrollment_subjects'), ['id' => $linkId, 'status' => 2]);
        (new ApplyCurriculumToEnrollmentsJob($schoolId, $curriculumId))->handle(
            app(SchoolContextScope::class),
            app(EnrollmentCurriculumPort::class),
            app(ApplyCurriculumToEnrollmentHandler::class),
        );
        $this->assertDatabaseHas(SchemaHelper::qualified('enrollment', 'enrollment_subjects'), ['id' => $linkId, 'status' => 2]);

        // Without the permission to change enrollments, «إلغاء» is refused.
        $this->actingAs($manager)->withSession(['current_school_id' => $schoolId])
            ->withHeader('X-Idempotency-Key', 'wfa4-cancel-denied')
            ->post('/curriculum/enrollment-subjects/'.$linkId.'/deactivate')
            ->assertForbidden();
    }

    #[Test]
    public function reactivating_a_curriculum_subject_gives_it_to_the_enrolled_students(): void
    {
        $schoolId = $this->createSchool('SCH-WFA5', 'WFA5 School');
        $yearId = $this->createAcademicYear('AY-WFA5');
        $enrollment = $this->createActiveEnrollmentForSchool($schoolId, $yearId, $this->createStudentForSchool($schoolId));
        $gradeLevelId = (int) DB::table(SchemaHelper::qualified('enrollment', 'classes'))
            ->where('id', $enrollment->class_id)
            ->value('grade_level_id');
        $kept = $this->createSubject('KEPT-WFA5');
        $returned = $this->createSubject('BACK-WFA5');
        $curriculumId = $this->createCurriculumWithSubjects($schoolId, $yearId, $gradeLevelId, [$kept, $returned]);
        DB::statement("SELECT set_config('app.current_school_id', ?, true)", [(string) $schoolId]);
        $lineId = (int) DB::table(SchemaHelper::qualified('curriculum', 'curriculum_subjects'))
            ->where('curriculum_id', $curriculumId)->where('subject_id', $returned)->value('id');
        // The line was inactive while the student got the curriculum: only the other subject reached the student.
        DB::table(SchemaHelper::qualified('curriculum', 'curriculum_subjects'))->where('id', $lineId)->update(['status' => 2]);
        (new ApplyCurriculumToEnrollmentsJob($schoolId, $curriculumId))->handle(
            app(SchoolContextScope::class),
            app(EnrollmentCurriculumPort::class),
            app(ApplyCurriculumToEnrollmentHandler::class),
        );
        $this->assertDatabaseMissing(SchemaHelper::qualified('enrollment', 'enrollment_subjects'), [
            'enrollment_id' => $enrollment->id, 'subject_id' => $returned,
        ]);

        $manager = User::factory()->create();
        app(SecurityPermissionSeeder::class)->grantCurriculumManager($manager, $schoolId);
        $this->actingAs($manager)->withSession(['current_school_id' => $schoolId])
            ->from('/curriculum/curricula/'.$curriculumId)->withHeader('X-Idempotency-Key', 'wfa5-reactivate')
            ->post('/curriculum/curriculum-subjects/'.$lineId.'/reactivate')
            ->assertSessionHas('success', 'flash.curriculum.subjectLinkReactivated');

        $this->assertDatabaseHas(SchemaHelper::qualified('enrollment', 'enrollment_subjects'), [
            'enrollment_id' => $enrollment->id, 'subject_id' => $returned, 'status' => 1,
        ]);
    }

    #[Test]
    public function enrollment_viewer_cannot_apply_curriculum(): void
    {
        $schoolId = $this->createSchool('SCH-WFA3', 'WFA3 School');
        $yearId = $this->createAcademicYear('AY-WFA3');
        $curriculumId = $this->createCurriculumWithSubjects($schoolId, $yearId, $this->createGradeLevel(), []);

        $viewer = User::factory()->create();
        app(SecurityPermissionSeeder::class)->grantEnrollmentViewer($viewer, $schoolId);
        $this->actingAs($viewer);
        $this->withSession(['current_school_id' => $schoolId]);

        $this->post('/curriculum/curricula/'.$curriculumId.'/apply-to-enrollments')->assertForbidden();
    }

    private function activeEnrollmentId(int $schoolId, int $studentId, int $yearId): int
    {
        DB::statement("SELECT set_config('app.current_school_id', ?, true)", [(string) $schoolId]);

        return (int) DB::table(SchemaHelper::qualified('enrollment', 'enrollments'))
            ->where('student_id', $studentId)
            ->where('academic_year_id', $yearId)
            ->where('status', 1)
            ->value('id');
    }

    private function createSubject(string $code): int
    {
        return (int) DB::table(SchemaHelper::qualified('curriculum', 'subjects'))->insertGetId([
            'code' => $code,
            'name' => 'Subject '.$code,
            'name_en' => 'Subject '.$code,
            'subject_type' => 1,
            'credit_hours' => 3,
            'max_grade' => 100,
            'pass_grade' => 50,
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
