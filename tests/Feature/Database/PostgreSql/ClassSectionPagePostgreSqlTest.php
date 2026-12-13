<?php

namespace Tests\Feature\Database\PostgreSql;

use App\Database\SchemaHelper;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\InteractsWithSecurity;
use Tests\Support\Database\PostgreSqlIntegrationTestCase;

/** «الصفوف والشعب» page — /organization/classes-sections. */
final class ClassSectionPagePostgreSqlTest extends PostgreSqlIntegrationTestCase
{
    use InteractsWithSecurity;

    #[Test]
    public function a_class_with_fewer_seats_than_its_sections_saves_with_a_warning(): void
    {
        [$schoolId, $yearId, $gradeId] = $this->seedSchool('CS-W');
        $this->actingAsEnrollmentManagerForSchool($schoolId);
        $go = fn (string $method, string $uri, array $payload, string $key) => $this->from('/organization/classes-sections')
            ->withHeader('X-Idempotency-Key', $key)->{$method}($uri, $payload);

        $go('post', '/organization/classes', ['academic_year_id' => $yearId, 'grade_level_id' => $gradeId, 'name' => 'الأول', 'capacity' => 50], 'cs-w-class');
        $classId = (int) DB::table('enrollment.classes')->where('school_id', $schoolId)->value('id');

        // 30 + 15 = 45 ≤ 50: no warning.
        $go('post', '/organization/sections', ['class_id' => $classId, 'name' => 'أ', 'capacity' => 30], 'cs-w-s1')->assertSessionMissing('toast');
        $go('post', '/organization/sections', ['class_id' => $classId, 'name' => 'ب', 'capacity' => 15], 'cs-w-s2')->assertSessionMissing('toast');

        // 45 + 20 = 65 > 50: saved, with a warning that names both numbers.
        $go('post', '/organization/sections', ['class_id' => $classId, 'name' => 'ج', 'capacity' => 20], 'cs-w-s3')
            ->assertSessionHas('success', 'flash.structure.sectionCreated')
            ->assertSessionHas('toast', ['type' => 'warning', 'message' => 'enrollment.class_capacity_below_sections?class=50&sections=65']);
        $this->assertSame(3, DB::table('enrollment.sections')->where('class_id', $classId)->count());

        // Raising the class capacity clears the warning; lowering it brings it back.
        $go('patch', '/organization/classes/'.$classId, ['grade_level_id' => $gradeId, 'name' => 'الأول', 'capacity' => 100], 'cs-w-c1')->assertSessionMissing('toast');
        $go('patch', '/organization/classes/'.$classId, ['grade_level_id' => $gradeId, 'name' => 'الأول', 'capacity' => 60], 'cs-w-c2')
            ->assertSessionHas('toast', ['type' => 'warning', 'message' => 'enrollment.class_capacity_below_sections?class=60&sections=65']);
    }

    #[Test]
    public function a_new_class_can_come_with_sections_or_none(): void
    {
        [$schoolId, $yearId, $gradeId] = $this->seedSchool('CS-SEC');
        $this->actingAsEnrollmentManagerForSchool($schoolId);
        $go = fn (string $method, string $uri, array $payload, string $key) => $this->from('/organization/classes-sections')
            ->withHeader('X-Idempotency-Key', $key)->{$method}($uri, $payload);

        // With sections A and C.
        $go('post', '/organization/classes', ['academic_year_id' => $yearId, 'grade_level_id' => $gradeId, 'name' => 'الأول', 'sections' => ['A', 'C']], 'cs-sec-1')
            ->assertSessionHas('success', 'flash.structure.classCreated');
        $classId = (int) DB::table('enrollment.classes')->where('school_id', $schoolId)->where('name', 'الأول')->value('id');
        $this->assertSame(['A', 'C'], DB::table('enrollment.sections')->where('class_id', $classId)->orderBy('name')->pluck('name')->all());

        // Retried with the same key: no duplicate sections.
        $go('post', '/organization/classes', ['academic_year_id' => $yearId, 'grade_level_id' => $gradeId, 'name' => 'الأول', 'sections' => ['A', 'C']], 'cs-sec-1');
        $this->assertSame(2, DB::table('enrollment.sections')->where('class_id', $classId)->count());

        // Without sections: a class only.
        $go('post', '/organization/classes', ['academic_year_id' => $yearId, 'grade_level_id' => $gradeId, 'name' => 'الثاني'], 'cs-sec-2')
            ->assertSessionHas('success', 'flash.structure.classCreated');
        $other = (int) DB::table('enrollment.classes')->where('school_id', $schoolId)->where('name', 'الثاني')->value('id');
        $this->assertSame(0, DB::table('enrollment.sections')->where('class_id', $other)->count());

        // A / B / C or another name («أخرى», owner's request 2026-12-13) up to 50 characters; no repeats; not on edit.
        $go('post', '/organization/classes', ['academic_year_id' => $yearId, 'grade_level_id' => $gradeId, 'name' => 'الثالث', 'sections' => ['D']], 'cs-sec-3')
            ->assertSessionHas('success', 'flash.structure.classCreated');
        $third = (int) DB::table('enrollment.classes')->where('school_id', $schoolId)->where('name', 'الثالث')->value('id');
        $this->assertSame(['D'], DB::table('enrollment.sections')->where('class_id', $third)->pluck('name')->all());
        $go('post', '/organization/classes', ['academic_year_id' => $yearId, 'grade_level_id' => $gradeId, 'name' => 'الرابع', 'sections' => [str_repeat('x', 51)]], 'cs-sec-3b')
            ->assertSessionHasErrors('sections.0');
        $go('post', '/organization/classes', ['academic_year_id' => $yearId, 'grade_level_id' => $gradeId, 'name' => 'الثالث', 'sections' => ['A', 'A']], 'cs-sec-4')
            ->assertSessionHasErrors('sections.0');
        $go('patch', '/organization/classes/'.$other, ['grade_level_id' => $gradeId, 'name' => 'الثاني', 'sections' => ['A']], 'cs-sec-5')
            ->assertSessionHasErrors('sections');
    }

    #[Test]
    public function the_form_sets_class_and_section_status(): void
    {
        [$schoolId, $yearId, $gradeId] = $this->seedSchool('CS-ST');
        $this->actingAsEnrollmentManagerForSchool($schoolId);
        $go = fn (string $method, string $uri, array $payload, string $key) => $this->from('/organization/classes-sections')
            ->withHeader('X-Idempotency-Key', $key)->{$method}($uri, $payload);

        // Added as «غير نشط» straight from the add form.
        $go('post', '/organization/classes', ['academic_year_id' => $yearId, 'grade_level_id' => $gradeId, 'name' => 'الثاني', 'status' => 2], 'cs-st-c')
            ->assertSessionHas('success', 'flash.structure.classCreated');
        $class = DB::table('enrollment.classes')->where('school_id', $schoolId)->first(['id', 'status']);
        $this->assertSame(2, (int) $class->status);

        // Edited back to «نشط», then a section added inactive and switched on from its edit form.
        $go('patch', '/organization/classes/'.$class->id, ['grade_level_id' => $gradeId, 'name' => 'الثاني', 'status' => 1], 'cs-st-c2');
        $this->assertSame(1, (int) DB::table('enrollment.classes')->where('id', $class->id)->value('status'));
        $go('post', '/organization/sections', ['class_id' => $class->id, 'name' => 'أ', 'status' => 2], 'cs-st-s');
        $sectionId = (int) DB::table('enrollment.sections')->where('class_id', $class->id)->value('id');
        $this->assertSame(2, (int) DB::table('enrollment.sections')->where('id', $sectionId)->value('status'));
        $go('patch', '/organization/sections/'.$sectionId, ['name' => 'أ', 'status' => 1], 'cs-st-s2');
        $this->assertSame(1, (int) DB::table('enrollment.sections')->where('id', $sectionId)->value('status'));

        // Only 1 / 2 are accepted.
        $go('patch', '/organization/sections/'.$sectionId, ['name' => 'أ', 'status' => 3], 'cs-st-s3')->assertSessionHasErrors('status');
    }

    #[Test]
    public function guest_is_redirected(): void
    {
        $this->get('/organization/classes-sections')->assertRedirect('/login');
    }

    #[Test]
    public function manager_creates_a_class_and_a_section_with_a_homeroom_teacher(): void
    {
        [$schoolId, $yearId, $gradeId] = $this->seedSchool('CS-A');
        $this->actingAsEnrollmentManagerForSchool($schoolId);
        $teacherId = $this->insertTeacher($schoolId, $yearId, 'HR-A');

        $this->from('/organization/classes-sections')
            ->withHeader('X-Idempotency-Key', 'cs-a-class')
            ->post('/organization/classes', [
                'academic_year_id' => $yearId,
                'grade_level_id' => $gradeId,
                'name' => 'الأول أ',
                'capacity' => 60,
            ])
            ->assertRedirect('/organization/classes-sections')
            ->assertSessionHas('success', 'flash.structure.classCreated');

        $classId = (int) DB::table('enrollment.classes')->where('school_id', $schoolId)->where('name', 'الأول أ')->value('id');
        $this->assertSame('CLS-1', DB::table('enrollment.classes')->where('id', $classId)->value('code'));

        $this->from('/organization/classes-sections')
            ->withHeader('X-Idempotency-Key', 'cs-a-section')
            ->post('/organization/sections', [
                'class_id' => $classId,
                'name' => 'A',
                'capacity' => 30,
                'homeroom_teacher_id' => $teacherId,
            ])
            ->assertSessionHas('success', 'flash.structure.sectionCreated');

        $section = DB::table('enrollment.sections')->where('class_id', $classId)->first();
        $this->assertNotNull($section);
        $this->assertSame('SEC-A', $section->code);
        $this->assertSame('A', $section->name);
        $this->assertSame($teacherId, (int) $section->homeroom_teacher_id);

        $this->get('/organization/classes-sections?academic_year_id='.$yearId)
            ->assertSuccessful()
            ->assertInertia(fn ($page) => $page
                ->component('organization/classes-sections')
                ->where('authorization.can_manage', true)
                ->has('classes', 1)
                ->where('classes.0.code', 'CLS-1')
                ->where('classes.0.sections.0.homeroom_teacher_id', $teacherId)
                ->where('classes.0.sections.0.enrolled', 0)
                ->where('teachers.0.id', $teacherId)
                ->etc());
    }

    #[Test]
    public function duplicate_names_and_foreign_homeroom_teachers_are_rejected(): void
    {
        [$schoolId, $yearId, $gradeId] = $this->seedSchool('CS-B');
        $this->actingAsEnrollmentManagerForSchool($schoolId);
        $classId = $this->insertClass($schoolId, $yearId, $gradeId, 'CLS-1', 'الثاني');

        $this->from('/organization/classes-sections')
            ->withHeader('X-Idempotency-Key', 'cs-b-dup')
            ->post('/organization/classes', ['academic_year_id' => $yearId, 'grade_level_id' => $gradeId, 'name' => 'الثاني'])
            ->assertSessionHasErrors(['class' => 'enrollment.class_name_taken']);

        // A teacher of another school is not a valid homeroom teacher here.
        [$otherSchool] = $this->seedSchool('CS-B2', $yearId, $gradeId);
        $foreignTeacher = $this->insertTeacher($otherSchool, $yearId, 'HR-B');
        DB::statement("SELECT set_config('app.current_school_id', ?, true)", [(string) $schoolId]);

        $this->from('/organization/classes-sections')
            ->withHeader('X-Idempotency-Key', 'cs-b-homeroom')
            ->post('/organization/sections', ['class_id' => $classId, 'name' => 'أ', 'homeroom_teacher_id' => $foreignTeacher])
            ->assertSessionHasErrors(['section' => 'enrollment.section_homeroom_invalid']);
    }

    #[Test]
    public function enrolled_classes_keep_their_grade_and_capacity_cannot_drop_below_enrolled(): void
    {
        [$schoolId, $yearId, $gradeId] = $this->seedSchool('CS-C');
        $this->actingAsEnrollmentManagerForSchool($schoolId);
        $otherGrade = (int) DB::table('academic.grade_levels')->insertGetId([
            'code' => 'G-CS-C2', 'name' => 'Other grade', 'level_order' => 12, 'education_stage' => 1, 'status' => 1,
        ]);
        $classId = $this->insertClass($schoolId, $yearId, $gradeId, 'CLS-1', 'الثالث');
        $sectionId = (int) DB::table('enrollment.sections')->insertGetId([
            'class_id' => $classId, 'code' => 'SEC-1', 'name' => 'أ', 'capacity' => 30, 'status' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach (['S1', 'S2'] as $tag) {
            $studentId = (int) DB::table('students.students')->insertGetId([
                'school_id' => $schoolId, 'student_code' => 'CS-C-'.$tag, 'first_name' => 'A', 'last_name' => $tag,
                'full_name' => 'A '.$tag, 'gender' => 1, 'birth_date' => '2010-01-01', 'status' => 1,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('enrollment.enrollments')->insert([
                'student_id' => $studentId, 'academic_year_id' => $yearId, 'school_id' => $schoolId,
                'class_id' => $classId, 'section_id' => $sectionId, 'status' => 1,
                'effective_from' => '2026-09-01', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $this->from('/organization/classes-sections')
            ->withHeader('X-Idempotency-Key', 'cs-c-grade')
            ->patch('/organization/classes/'.$classId, ['grade_level_id' => $otherGrade, 'name' => 'الثالث'])
            ->assertSessionHasErrors(['class' => 'enrollment.class_grade_level_locked']);

        $this->from('/organization/classes-sections')
            ->withHeader('X-Idempotency-Key', 'cs-c-capacity')
            ->patch('/organization/sections/'.$sectionId, ['name' => 'أ', 'capacity' => 1])
            ->assertSessionHasErrors(['section' => 'enrollment.section_capacity_below_enrolled']);

        $this->from('/organization/classes-sections')
            ->withHeader('X-Idempotency-Key', 'cs-c-ok')
            ->patch('/organization/sections/'.$sectionId, ['name' => 'أ', 'capacity' => 2])
            ->assertSessionHas('success', 'flash.structure.sectionUpdated');
    }

    #[Test]
    public function viewer_without_update_permission_cannot_create_classes(): void
    {
        [$schoolId, $yearId, $gradeId] = $this->seedSchool('CS-D');
        $this->actingAsTeachersViewerForSchool($schoolId);

        $this->withHeader('X-Idempotency-Key', 'cs-d-class')
            ->post('/organization/classes', ['academic_year_id' => $yearId, 'grade_level_id' => $gradeId, 'name' => 'X'])
            ->assertForbidden();
    }

    /**
     * @return array{0:int,1:int,2:int} school, year, grade level
     */
    private function seedSchool(string $tag, ?int $yearId = null, ?int $gradeId = null): array
    {
        $schoolId = $this->createSchool('SCH-'.$tag, 'School '.$tag);
        $yearId ??= $this->createAcademicYear('AY-'.$tag);
        $gradeId ??= (int) DB::table('academic.grade_levels')->insertGetId([
            'code' => 'G-'.$tag, 'name' => 'Grade '.$tag, 'level_order' => 10, 'education_stage' => 1, 'status' => 1,
        ]);

        return [$schoolId, $yearId, $gradeId];
    }

    private function insertClass(int $schoolId, int $yearId, int $gradeId, string $code, string $name): int
    {
        DB::statement("SELECT set_config('app.current_school_id', ?, true)", [(string) $schoolId]);

        return (int) DB::table(SchemaHelper::qualified('enrollment', 'classes'))->insertGetId([
            'school_id' => $schoolId, 'academic_year_id' => $yearId, 'grade_level_id' => $gradeId,
            'code' => $code, 'name' => $name, 'capacity' => 50, 'status' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function insertTeacher(int $schoolId, int $yearId, string $tag): int
    {
        $id = (int) DB::table(SchemaHelper::qualified('teachers', 'teachers'))->insertGetId([
            'employee_code' => 'T'.substr(uniqid($tag), -10), 'first_name' => 'T', 'last_name' => $tag,
            'full_name' => 'T '.$tag, 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::statement("SELECT set_config('app.current_school_id', ?, true)", [(string) $schoolId]);
        DB::table(SchemaHelper::qualified('teachers', 'teacher_schools'))->insert([
            'teacher_id' => $id, 'school_id' => $schoolId, 'academic_year_id' => $yearId,
            'is_primary' => true, 'created_at' => now(),
        ]);

        return $id;
    }
}
