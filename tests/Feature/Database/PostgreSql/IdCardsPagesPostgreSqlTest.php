<?php

namespace Tests\Feature\Database\PostgreSql;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\InteractsWithSecurity;
use Tests\Support\Database\PostgreSqlIntegrationTestCase;

/**
 * «البطاقات التعريفية» (owner's request, 2026-12-15): /teachers/cards and /students/cards — one card per teacher of
 * the year, one per student of the chosen class (and section), the school's own only, behind the lists' permissions.
 */
final class IdCardsPagesPostgreSqlTest extends PostgreSqlIntegrationTestCase
{
    use InteractsWithSecurity;

    #[Test]
    public function teacher_cards_show_the_years_teachers_with_title_code_and_post(): void
    {
        $schoolId = $this->createSchool('SCH-IDC-T', 'School IDC T');
        $yearId = $this->createAcademicYear('AY-IDC-T');
        $this->actingAsTeachersManagerForSchool($schoolId);
        $titleId = DB::table('teachers.academic_titles')->where('status', 1)->orderBy('id')->value('id');
        $teacher = $this->insertTeacher($schoolId, $yearId, 'TIDC-0001', 'زينب علي', $titleId !== null ? (int) $titleId : null, 'رئيس قسم');
        $this->insertTeacher($schoolId, $yearId, null, 'باسم حسن', null, null);

        $otherSchool = $this->createSchool('SCH-IDC-T2', 'School IDC T2');
        $this->insertTeacher($otherSchool, $yearId, 'TIDC-FOREIGN', 'غريب', null, null);

        $this->get('/teachers/cards?academic_year_id='.$yearId)
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('teachers/cards')
                ->has('cards', 2)
                ->where('cards.0.name', 'باسم حسن')
                ->where('cards.0.code', null)
                ->where('cards.1.id', $teacher)
                ->where('cards.1.code', 'TIDC-0001')
                ->where('cards.1.position', 'رئيس قسم')
                ->where('cards.1.title', $titleId !== null ? (string) DB::table('teachers.academic_titles')->where('id', $titleId)->value('name') : null)
                ->where('filters.academic_year_id', $yearId)
                ->where('link', route('exams.transcript.sheet')));
    }

    #[Test]
    public function teacher_cards_list_each_subject_with_its_types_class_sections_and_hours(): void
    {
        $schoolId = $this->createSchool('SCH-IDC-A', 'School IDC A');
        $yearId = $this->createAcademicYear('AY-IDC-A');
        $gradeId = $this->createGradeLevel('G-IDC-A');
        $this->actingAsTeachersManagerForSchool($schoolId);
        $branch = (int) DB::table('organization.branches')->insertGetId([
            'school_id' => $schoolId, 'code' => 'BR-IDC-A', 'name' => 'الحاسوب', 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $subject = (int) DB::table('curriculum.subjects')->insertGetId([
            'code' => 'NET-IDC-A', 'name' => 'شبكات الحاسوب', 'name_en' => 'NET-IDC-A', 'subject_type' => 2,
            'credit_hours' => 5, 'max_grade' => 100, 'pass_grade' => 50, 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('curriculum.subject_types')->where('subject_id', $subject)->delete();
        DB::table('curriculum.subject_types')->insert([
            ['subject_id' => $subject, 'subject_type' => 2, 'hours' => 2, 'created_at' => now()],
            ['subject_id' => $subject, 'subject_type' => 3, 'hours' => 3, 'created_at' => now()],
        ]);
        $class = $this->createClassForSchool($schoolId, $yearId, $gradeId);
        $a = (int) $this->createSectionForClass((int) $class->id)->id;
        $b = (int) $this->createSectionForClass((int) $class->id)->id;
        DB::table('enrollment.sections')->where('id', $a)->update(['name' => 'A']);
        DB::table('enrollment.sections')->where('id', $b)->update(['name' => 'B']);
        $teacher = $this->insertTeacher($schoolId, $yearId, 'TIDC-A', 'سعاد', null, null);
        DB::table('teachers.teachers')->where('id', $teacher)->update(['degree' => 3, 'specialization_field' => 'شبكات']);
        foreach ([$a, $b] as $section) {
            DB::table('teachers.teaching_assignments')->insert([
                'teacher_id' => $teacher, 'school_id' => $schoolId, 'academic_year_id' => $yearId, 'subject_id' => $subject,
                'branch_id' => $branch, 'class_id' => (int) $class->id, 'section_id' => $section, 'role' => 1, 'status' => 1,
                'effective_from' => now()->toDateString(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $this->get('/teachers/cards?academic_year_id='.$yearId)
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('cards.0.degree', 3)
                ->where('cards.0.specialty', 'شبكات')
                ->has('cards.0.subjects', 1)
                ->where('cards.0.subjects.0.subject', 'شبكات الحاسوب')
                ->where('cards.0.subjects.0.types', [2, 3])
                ->where('cards.0.subjects.0.class', (string) $class->name)
                ->where('cards.0.subjects.0.sections', ['A', 'B'])
                ->where('cards.0.subjects.0.hours', 5)
                ->has('cards.0.places', 2)
                ->where('cards.0.places.0.branch_id', $branch)
                ->where('cards.0.places.0.subject_id', $subject));
    }

    #[Test]
    public function teacher_cards_need_the_teachers_permission(): void
    {
        $schoolId = $this->createSchool('SCH-IDC-T3', 'School IDC T3');
        $this->createAcademicYear('AY-IDC-T3');
        $this->actingAsStudentManagerWeb(null, $schoolId);

        $this->get('/teachers/cards')->assertForbidden();
    }

    #[Test]
    public function student_cards_filter_by_class_and_section_with_views_and_pages(): void
    {
        $schoolId = $this->createSchool('SCH-IDC-S', 'School IDC S');
        $yearId = $this->createAcademicYear('AY-IDC-S');
        $gradeId = $this->createGradeLevel('G-IDC-S');
        $this->actingAsStudentManagerWeb(null, $schoolId);
        $class = (int) $this->createClassForSchool($schoolId, $yearId, $gradeId)->id;
        $a = (int) $this->createSectionForClass($class)->id;
        $b = (int) $this->createSectionForClass($class)->id;
        $otherClass = (int) $this->createClassForSchool($schoolId, $yearId, $gradeId)->id;
        $otherSection = (int) $this->createSectionForClass($otherClass)->id;

        $first = $this->enroll($schoolId, $yearId, $class, $a, 'SIDC-1', 'أحمد');
        $this->enroll($schoolId, $yearId, $class, $b, 'SIDC-2', 'بشير', 1, 2, '');
        $this->enroll($schoolId, $yearId, $otherClass, $otherSection, 'SIDC-3', 'جعفر');
        // A placement that ended is not on the cards.
        $this->enroll($schoolId, $yearId, $class, $a, 'SIDC-4', 'داود', 2);

        $this->get('/students/cards?academic_year_id='.$yearId)
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('students/cards')
                ->has('cards', 3)
                ->where('total', 3)
                ->has('options.classes', 2)
                ->where('link', route('login')));

        $this->get('/students/cards?academic_year_id='.$yearId.'&class_id='.$class)
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('cards', 2)
                ->where('filters.class_id', [$class])
                ->where('counts.all', 2)
                ->where('counts.female', 1)
                ->where('counts.without_code', 1));

        $this->get('/students/cards?academic_year_id='.$yearId.'&class_id='.$class.'&section_id='.$a)
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('cards', 1)
                ->where('cards.0.id', $first)
                ->where('cards.0.code', 'SIDC-1'));

        // A view narrows the cards; the counts stay those of the filters.
        $this->get('/students/cards?academic_year_id='.$yearId.'&view=without_code')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('cards', 1)->where('total', 1)->where('counts.all', 3)->where('cards.0.code', null));

        // Pages: 6 a page at least, so 3 students make one page; page 2 is empty.
        $this->get('/students/cards?academic_year_id='.$yearId.'&per_page=6&page=2')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('cards', 0)->where('total', 3)->where('filters.page', 2)->where('filters.per_page', 6));
    }

    #[Test]
    public function student_cards_show_only_the_schools_own_students(): void
    {
        $schoolId = $this->createSchool('SCH-IDC-S2', 'School IDC S2');
        $yearId = $this->createAcademicYear('AY-IDC-S2');
        $gradeId = $this->createGradeLevel('G-IDC-S2');
        $other = $this->createSchool('SCH-IDC-S3', 'School IDC S3');
        $foreignClass = (int) $this->createClassForSchool($other, $yearId, $gradeId)->id;
        $foreignSection = (int) $this->createSectionForClass($foreignClass)->id;
        $this->enroll($other, $yearId, $foreignClass, $foreignSection, 'SIDC-F', 'غريب');
        $this->actingAsStudentManagerWeb(null, $schoolId);

        $this->get('/students/cards?academic_year_id='.$yearId.'&class_id='.$foreignClass)
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('cards', 0)->where('total', 0)->has('options.classes', 0));
        $this->get('/students/cards?academic_year_id='.$yearId)
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('cards', 0));
    }

    private function insertTeacher(int $schoolId, int $yearId, ?string $code, string $name, ?int $titleId, ?string $post): int
    {
        $id = (int) DB::table('teachers.teachers')->insertGetId([
            'employee_code' => $code, 'first_name' => $name, 'last_name' => 'س', 'full_name' => $name,
            'academic_title_id' => $titleId, 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('teachers.teacher_schools')->insert([
            'teacher_id' => $id, 'school_id' => $schoolId, 'academic_year_id' => $yearId, 'is_primary' => true,
            'position_title' => $post, 'created_at' => now(),
        ]);

        return $id;
    }

    private function enroll(int $schoolId, int $yearId, int $classId, int $sectionId, ?string $code, string $name, int $status = 1, int $gender = 1, ?string $recordCode = 'same'): int
    {
        $studentId = (int) DB::table('students.students')->insertGetId([
            'school_id' => $schoolId, 'student_code' => $recordCode === 'same' ? $code : $recordCode, 'first_name' => $name, 'last_name' => 'س',
            'full_name' => $name, 'gender' => $gender, 'birth_date' => '2010-01-01', 'status' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('enrollment.enrollments')->insert([
            'student_id' => $studentId, 'academic_year_id' => $yearId, 'school_id' => $schoolId,
            'class_id' => $classId, 'section_id' => $sectionId, 'status' => $status,
            'effective_from' => '2026-09-01', 'effective_to' => $status === 1 ? null : '2026-10-01',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $studentId;
    }
}
