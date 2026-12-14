<?php

namespace Tests\Feature\Database\PostgreSql;

use App\Domain\Enrollment\Repositories\EnrollmentPlacementRepositoryInterface;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\InteractsWithSecurity;
use Tests\Support\Database\PostgreSqlIntegrationTestCase;

/**
 * «الصفوف والشعب» (owner's request, 2026-12-13): classes under a branch and department («الفرع والاختصاص»), with a
 * description and a typed code; sections with «السعة المسموح بها» and «الحد الأقصى» — enrollment past the allowed
 * capacity is made with a warning, past the maximum it is refused.
 */
final class ClassStructureDetailsPostgreSqlTest extends PostgreSqlIntegrationTestCase
{
    use InteractsWithSecurity;

    private int $schoolId;

    private int $yearId;

    private int $gradeId;

    private function seedSchool(string $tag): void
    {
        $this->schoolId = $this->createSchool('SCH-'.$tag, 'School '.$tag);
        $this->yearId = $this->createAcademicYear('AY-'.$tag);
        $this->gradeId = (int) DB::table('academic.grade_levels')->insertGetId([
            'code' => 'G-'.$tag, 'name' => 'الأول', 'level_order' => 10, 'education_stage' => 1, 'status' => 1,
        ]);
        $this->actingAsEnrollmentManagerForSchool($this->schoolId);
    }

    private function branch(string $code, int $status = 1): int
    {
        return (int) DB::table('organization.branches')->insertGetId([
            'school_id' => $this->schoolId, 'code' => $code, 'name' => 'فرع '.$code, 'status' => $status,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function department(int $branchId, string $code): int
    {
        return (int) DB::table('organization.departments')->insertGetId([
            'school_id' => $this->schoolId, 'branch_id' => $branchId, 'code' => $code, 'name' => 'اختصاص '.$code,
            'department_type' => 1, 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @param  array<string, mixed>  $payload */
    private function go(string $method, string $uri, array $payload)
    {
        return $this->from('/organization/classes-sections')
            ->withHeader('X-Idempotency-Key', 'csd-'.bin2hex(random_bytes(6)))
            ->{$method}($uri, $payload);
    }

    /** @param  array<string, mixed>  $extra */
    private function addClass(string $name, ?int $branchId, ?int $departmentId, array $extra = [])
    {
        return $this->go('post', '/organization/classes', [
            'academic_year_id' => $this->yearId, 'grade_level_id' => $this->gradeId, 'name' => $name,
            'with_details' => true, 'branch_id' => $branchId, 'department_id' => $departmentId,
        ] + $extra);
    }

    #[Test]
    public function a_class_belongs_to_a_branch_and_department_and_its_name_is_unique_within_the_department(): void
    {
        $this->seedSchool('CSD-A');
        $branch = $this->branch('BR-1');
        $computing = $this->department($branch, 'DEP-1');
        $electric = $this->department($branch, 'DEP-2');
        $otherBranch = $this->branch('BR-2');

        $this->addClass('الأول', $branch, $computing, ['description' => 'صف أول حاسوب', 'code' => 'CMP-1', 'sections' => ['A']])
            ->assertSessionHas('success', 'flash.structure.classCreated');
        $class = DB::table('enrollment.classes')->where('school_id', $this->schoolId)->where('code', 'CMP-1')->first();
        $this->assertNotNull($class);
        $this->assertSame([$branch, $computing, 'صف أول حاسوب'], [(int) $class->branch_id, (int) $class->department_id, $class->description]);

        // «الأول» again: another department may have it, the same department may not.
        $this->addClass('الأول', $branch, $electric)->assertSessionHas('success', 'flash.structure.classCreated');
        $this->addClass('الأول', $branch, $computing)->assertSessionHasErrors(['class' => 'enrollment.class_name_taken']);

        // A department needs its own branch; a typed code is unique in the year.
        $this->addClass('الثاني', null, $computing)->assertSessionHasErrors(['class' => 'enrollment.class_branch_required']);
        $this->addClass('الثاني', $otherBranch, $computing)->assertSessionHasErrors(['class' => 'enrollment.class_department_invalid']);
        $this->addClass('الثاني', $branch, $computing, ['code' => 'CMP-1'])->assertSessionHasErrors(['class' => 'enrollment.class_code_taken']);
        $this->addClass('الثاني', $branch, $computing, ['code' => 'bad code!'])->assertSessionHasErrors(['class' => 'enrollment.class_code_invalid']);

        // The page sends the branches with their departments and each class's details.
        $this->get('/organization/classes-sections?academic_year_id='.$this->yearId)->assertOk()->assertInertia(fn ($page) => $page
            ->component('organization/classes-sections')
            ->has('branches', 2)
            ->where('classes', fn ($classes): bool => collect($classes)->contains(fn ($c): bool => $c['code'] === 'CMP-1' && $c['department_id'] === $computing && $c['description'] === 'صف أول حاسوب')));

        // An older caller (no details) changes nothing of them.
        $this->go('patch', '/organization/classes/'.$class->id, ['grade_level_id' => $this->gradeId, 'name' => 'الأول'])
            ->assertSessionHas('success', 'flash.structure.classUpdated');
        $this->assertSame($computing, (int) DB::table('enrollment.classes')->where('id', $class->id)->value('department_id'));
    }

    #[Test]
    public function every_page_learns_which_classes_have_a_single_section(): void
    {
        $this->seedSchool('CSD-D');
        $branch = $this->branch('BR-1');
        $computing = $this->department($branch, 'DEP-1');
        $electric = $this->department($branch, 'DEP-2');
        // «الأول» in two departments (a name not unique in the year): one with one section, one with two.
        $this->addClass('الأول', $branch, $computing, ['sections' => ['A']])->assertSessionHas('success');
        $this->addClass('الأول', $branch, $electric, ['sections' => ['A', 'B']])->assertSessionHas('success');
        // «الثاني» once, with one section.
        $this->addClass('الثاني', $branch, $computing, ['sections' => ['A']])->assertSessionHas('success');

        $sole = DB::table('enrollment.sections as s')->join('enrollment.classes as c', 'c.id', '=', 's.class_id')
            ->where('c.school_id', $this->schoolId)->whereIn('c.department_id', [$computing])->orderBy('c.name')->pluck('s.id', 'c.name');

        $this->get('/organization/classes-sections?academic_year_id='.$this->yearId)->assertOk()->assertInertia(fn ($page) => $page
            ->has('soleSections', 2)
            ->where('soleSections', fn ($rows): bool => collect($rows)->sortBy('class_name')->values()->map(fn ($r): array => [$r['class_name'], $r['id'], $r['name_unique']])->all()
                === [['الأول', (int) $sole['الأول'], false], ['الثاني', (int) $sole['الثاني'], true]]));
    }

    #[Test]
    public function without_a_grade_level_the_class_takes_the_one_named_like_it(): void
    {
        $this->seedSchool('CSD-C');
        $branch = $this->branch('BR-1');
        $department = $this->department($branch, 'DEP-1');
        $post = fn (string $name) => $this->go('post', '/organization/classes', [
            'academic_year_id' => $this->yearId, 'name' => $name,
            'with_details' => true, 'branch_id' => $branch, 'department_id' => $department,
        ]);

        // «الأول» exists (the seed above): it is used, nothing new is made.
        $levels = DB::table('academic.grade_levels')->count();
        $post('الأول')->assertSessionHas('success', 'flash.structure.classCreated');
        $this->assertSame($this->gradeId, (int) DB::table('enrollment.classes')->where('school_id', $this->schoolId)->where('name', 'الأول')->value('grade_level_id'));
        $this->assertSame($levels, DB::table('academic.grade_levels')->count());

        // «تمهيدي» (أخرى): a level of that name is made after the last one, and used again next time.
        $post('تمهيدي')->assertSessionHas('success', 'flash.structure.classCreated');
        $made = DB::table('academic.grade_levels')->where('name', 'تمهيدي')->first();
        $this->assertNotNull($made);
        $this->assertSame((int) $made->id, (int) DB::table('enrollment.classes')->where('school_id', $this->schoolId)->where('name', 'تمهيدي')->value('grade_level_id'));
        $this->assertSame(1, DB::table('academic.grade_levels')->where('name', 'تمهيدي')->count());
    }

    #[Test]
    public function a_section_has_an_allowed_capacity_and_a_maximum_and_enrollment_follows_them(): void
    {
        $this->seedSchool('CSD-B');
        $branch = $this->branch('BR-1');
        $department = $this->department($branch, 'DEP-1');
        $this->addClass('الأول', $branch, $department)->assertSessionHas('success');
        $classId = (int) DB::table('enrollment.classes')->where('school_id', $this->schoolId)->value('id');

        $section = ['class_id' => $classId, 'name' => 'علمي', 'capacity' => 2, 'with_details' => true];
        $this->go('post', '/organization/sections', $section + ['max_capacity' => 1])
            ->assertSessionHasErrors(['section' => 'enrollment.section_max_below_capacity']);
        $this->go('post', '/organization/sections', $section + ['max_capacity' => 3, 'description' => 'شعبة أخرى', 'code' => 'SCI'])
            ->assertSessionHas('success', 'flash.structure.sectionCreated');
        $sectionRow = DB::table('enrollment.sections')->where('class_id', $classId)->first();
        $this->assertSame(['علمي', 'SCI', 2, 3], [$sectionRow->name, $sectionRow->code, (int) $sectionRow->capacity, (int) $sectionRow->max_capacity]);

        $placement = app(EnrollmentPlacementRepositoryInterface::class);
        $enroll = function () use ($classId, $sectionRow): void {
            $student = (int) DB::table('students.students')->insertGetId([
                'school_id' => $this->schoolId, 'student_code' => 'CSD-'.bin2hex(random_bytes(4)), 'first_name' => 'S', 'last_name' => 'T',
                'full_name' => 'S T', 'gender' => 1, 'birth_date' => '2012-01-01', 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('enrollment.enrollments')->insert([
                'student_id' => $student, 'academic_year_id' => $this->yearId, 'school_id' => $this->schoolId,
                'class_id' => $classId, 'section_id' => $sectionRow->id, 'status' => 1, 'effective_from' => now()->format('Y-m-d'),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        };

        // Below the allowed capacity: no warning, not full.
        $enroll();
        $this->assertFalse($placement->sectionOverAllowedCapacity($sectionRow->id, $this->yearId));
        // Allowed capacity reached: the next enrollment is made with a warning (the maximum is 3).
        $enroll();
        $this->assertTrue($placement->sectionOverAllowedCapacity($sectionRow->id, $this->yearId));
        $this->assertFalse($placement->placementIsFull($classId, $sectionRow->id, $this->yearId));
        // Maximum reached: refused.
        $enroll();
        $this->assertTrue($placement->placementIsFull($classId, $sectionRow->id, $this->yearId));

        // The maximum never drops below the students the section holds.
        $this->go('patch', '/organization/sections/'.$sectionRow->id, ['name' => 'علمي', 'capacity' => 2, 'max_capacity' => 2, 'with_details' => true])
            ->assertSessionHasErrors(['section' => 'enrollment.section_capacity_below_enrolled']);
    }
}
