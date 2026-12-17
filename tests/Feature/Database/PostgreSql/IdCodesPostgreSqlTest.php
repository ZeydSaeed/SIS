<?php

namespace Tests\Feature\Database\PostgreSql;

use App\Application\IdCodes\Commands\ExpireIdCodesCommand;
use App\Application\IdCodes\Commands\ExpireIdCodesHandler;
use App\Domain\IdCodes\Services\IdCodeGenerator;
use App\Domain\IdCodes\Services\ValidityPolicy;
use App\Domain\IdCodes\ValueObjects\ValidityMode;
use App\Infrastructure\Jobs\IssueIdCodesJob;
use App\Models\User;
use App\Support\Ops\OpsWorkspaceBootstrap;
use Database\Seeders\SecurityPermissionSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\Database\PostgreSqlIntegrationTestCase;

/**
 * «الأرقام التعريفية» (owner's request, 2026-12-13): categories with their first letter and validity; codes for the
 * students, the teachers and the staff duties — for those without one, the expired ones, a selection or everyone;
 * revoking; older codes kept as they are; history never deleted; the daily expiry.
 */
final class IdCodesPostgreSqlTest extends PostgreSqlIntegrationTestCase
{
    private int $schoolId;

    private int $yearId;

    private User $user;

    private function manager(): User
    {
        $user = User::factory()->create();
        config(['security.ops_bootstrap_enabled' => true]);
        $context = app(OpsWorkspaceBootstrap::class)->bootstrapFor($user);
        $this->schoolId = $context['school_id'];
        $this->yearId = (int) $context['academic_year_id'];
        (new SecurityPermissionSeeder)->run();
        // A school made before the migration got the default S / T categories; each test sets its own.
        DB::table('security.id_code_categories')->where('school_id', $this->schoolId)->update(['status' => 2]);
        (new SecurityPermissionSeeder)->assignRole($user, 'idcodes_manager', $this->schoolId);
        $this->actingAs($user)->withSession(['current_school_id' => $this->schoolId]);
        $this->user = $user;

        return $user;
    }

    /** @param  array<string, mixed>  $data */
    private function write(string $method, string $url, array $data = [], string $key = '')
    {
        return $this->withHeader('X-Idempotency-Key', $key !== '' ? $key : 'test-'.bin2hex(random_bytes(6)))
            ->{$method}($url, $data);
    }

    private function category(int $kind, string $name, string $prefix, int $mode = 1, ?int $value = null, bool $promotion = false): int
    {
        $this->write('post', '/id-codes/categories', [
            'kind' => $kind, 'name' => $name, 'prefix' => $prefix, 'validity_mode' => $mode,
            'validity_value' => $value, 'renew_on_promotion' => $promotion, 'is_active' => true,
        ])->assertSessionHasNoErrors();

        return (int) DB::table('security.id_code_categories')->where('school_id', $this->schoolId)->where('prefix', $prefix)->where('status', 1)->value('id');
    }

    private function student(string $code, int $status = 1): int
    {
        return (int) DB::table('students.students')->insertGetId([
            'school_id' => $this->schoolId, 'student_code' => $code, 'first_name' => 'S', 'last_name' => $code,
            'full_name' => 'طالب '.$code, 'gender' => 1, 'birth_date' => '2012-01-01', 'status' => $status,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function teacher(string $code): int
    {
        $id = (int) DB::table('teachers.teachers')->insertGetId([
            'employee_code' => $code, 'first_name' => 'T', 'last_name' => $code, 'full_name' => 'مدرس '.$code,
            'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('teachers.teacher_schools')->insert([
            'teacher_id' => $id, 'school_id' => $this->schoolId, 'academic_year_id' => $this->yearId, 'is_primary' => true,
        ]);

        return $id;
    }

    /** @return list<object> */
    private function codesOf(int $kind, int $holderId): array
    {
        return DB::table('security.id_codes')->where('holder_type', $kind)->where('holder_id', $holderId)->orderBy('id')->get()->all();
    }

    #[Test]
    public function the_generator_uses_the_chosen_letter_and_the_cyber_security_shape(): void
    {
        $generator = new IdCodeGenerator;
        foreach (str_split(IdCodeGenerator::LETTERS) as $letter) {
            $code = $generator->generate($letter);
            $this->assertMatchesRegularExpression('/^'.$letter.'[ABCDEFGHJKMNPQRSTUVWXYZ2-9]{3}-[ABCDEFGHJKMNPQRSTUVWXYZ2-9]{4}$/', $code);
            $this->assertTrue(IdCodeGenerator::follows($code, $letter));
        }
        $this->assertFalse(IdCodeGenerator::follows('STU-000123', 'S'));
        $this->assertFalse(IdCodeGenerator::follows('TK7M-Q2XZ', 'S'));

        $issued = new \DateTimeImmutable('2026-12-13');
        $this->assertNull(ValidityPolicy::validUntil(ValidityMode::UntilRevoked, null, $issued, []));
        $this->assertSame('2027-03-12', ValidityPolicy::validUntil(ValidityMode::Months, 3, $issued, []));
        $this->assertSame('2027-06-30', ValidityPolicy::validUntil(ValidityMode::AcademicYears, 1, $issued, ['2027-06-30']));
        $this->assertSame('2029-06-30', ValidityPolicy::validUntil(ValidityMode::AcademicYears, 3, $issued, ['2027-06-30']));
    }

    #[Test]
    public function categories_keep_one_letter_each_and_one_for_students_and_teachers(): void
    {
        $this->manager();
        $this->get('/id-codes?tab=settings')->assertOk()->assertInertia(fn ($page) => $page
            ->component('id-codes/index')
            ->where('authorization.can_manage', true)
            ->has('letters', 26));

        $this->category(1, 'الطلاب', 'S');
        $this->category(2, 'المدرسون', 'T');
        $this->category(3, 'رئيس القسم', 'H');

        // The same letter again, a second students' category, and a bad letter are refused.
        $this->write('post', '/id-codes/categories', ['kind' => 3, 'name' => 'عضو اللجنة', 'prefix' => 'H', 'validity_mode' => 1])
            ->assertSessionHasErrors(['id_codes' => 'idcodes.prefix_taken']);
        $this->write('post', '/id-codes/categories', ['kind' => 1, 'name' => 'طلاب 2', 'prefix' => 'Q', 'validity_mode' => 1])
            ->assertSessionHasErrors(['id_codes' => 'idcodes.kind_taken']);
        $this->write('post', '/id-codes/categories', ['kind' => 3, 'name' => 'x', 'prefix' => '1', 'validity_mode' => 1])
            ->assertSessionHasErrors('prefix');
        $this->write('post', '/id-codes/categories', ['kind' => 3, 'name' => 'x', 'prefix' => 'E', 'validity_mode' => 2])
            ->assertSessionHasErrors(['id_codes' => 'idcodes.validity_value_invalid']);
        $this->write('post', '/id-codes/categories', ['kind' => 2, 'name' => 'x', 'prefix' => 'E', 'validity_mode' => 1, 'renew_on_promotion' => true])
            ->assertSessionHasErrors(['id_codes' => 'idcodes.promotion_students_only']);

        // A lower-case letter is taken as upper case.
        $this->category(3, 'عضو اللجنة الامتحانية', 'e');
        $this->assertSame(4, DB::table('security.id_code_categories')->where('school_id', $this->schoolId)->where('status', 1)->count());
    }

    #[Test]
    public function codes_are_issued_for_those_without_one_and_older_codes_stay_until_replaced(): void
    {
        $this->manager();
        $this->category(1, 'الطلاب', 'S');
        $a = $this->student('OLD-A');
        $b = $this->student('OLD-B');
        $graduated = $this->student('OLD-G', 3);

        // Nothing changes on its own: the old codes are shown as «legacy».
        $this->get('/id-codes?tab=students')->assertOk()->assertInertia(fn ($page) => $page
            ->where('counts.legacy', 3)
            ->where('counts.current', 0));

        // A new code for one selected student only.
        $this->write('post', '/id-codes/issue', ['kind' => 'students', 'target' => 'selected', 'ids' => [$a]])->assertSessionHasNoErrors();
        $codeA = (string) DB::table('students.students')->where('id', $a)->value('student_code');
        $this->assertTrue(IdCodeGenerator::follows($codeA, 'S'));
        $this->assertSame('OLD-B', DB::table('students.students')->where('id', $b)->value('student_code'));
        $this->assertSame('OLD-A', $this->codesOf(1, $a)[0]->previous_code);

        // «لمن لا يملك رقماً»: only those with no code at all — B keeps its older code (PD-028), A keeps its new one,
        // the graduated student is left out.
        $this->write('post', '/id-codes/issue', ['kind' => 'students', 'target' => 'missing'], 'missing-1')->assertSessionHasNoErrors();
        $this->assertSame($codeA, DB::table('students.students')->where('id', $a)->value('student_code'));
        $this->assertSame('OLD-B', DB::table('students.students')->where('id', $b)->value('student_code'));
        $this->assertSame('OLD-G', DB::table('students.students')->where('id', $graduated)->value('student_code'));
        $this->assertCount(0, $this->codesOf(1, $b));
        $this->assertCount(1, $this->codesOf(1, $a));

        // «إعادة تعيين» for A: the old code is replaced, kept in the history, and never given again.
        $this->write('post', '/id-codes/issue', ['kind' => 'students', 'target' => 'selected', 'ids' => [$a]])->assertSessionHasNoErrors();
        $history = $this->codesOf(1, $a);
        $this->assertCount(2, $history);
        $this->assertSame(2, (int) $history[0]->status);
        $this->assertSame(1, (int) $history[1]->status);
        $this->assertSame($codeA, $history[1]->previous_code);
        $this->assertNotSame($codeA, DB::table('students.students')->where('id', $a)->value('student_code'));

        // History is never deleted nor rewritten.
        $this->expectException(QueryException::class);
        DB::table('security.id_codes')->where('id', $history[0]->id)->delete();
    }

    #[Test]
    public function students_and_teachers_show_and_filter_by_branch_department_class_and_section(): void
    {
        $this->manager();
        $now = ['created_at' => now(), 'updated_at' => now()];
        $branch = (int) DB::table('organization.branches')->insertGetId(['school_id' => $this->schoolId, 'code' => 'BR-T', 'name' => 'الصناعي'] + $now);
        $dep = fn (string $code, string $name): int => (int) DB::table('organization.departments')->insertGetId([
            'school_id' => $this->schoolId, 'branch_id' => $branch, 'code' => $code, 'name' => $name, 'department_type' => 1,
        ] + $now);
        $electric = $dep('DEP-E', 'الكهرباء');
        $mechanic = $dep('DEP-M', 'الميكانيك');
        $grade = (int) (DB::table('academic.grade_levels')->where('code', 'G1')->value('id')
            ?? DB::table('academic.grade_levels')->insertGetId(['code' => 'G1', 'name' => 'الأول', 'level_order' => 1, 'education_stage' => 3]));
        // Each department has its own «الأول»: the mechanics one with two sections, the electricity one with one.
        $class = fn (int $department, string $code): int => (int) DB::table('enrollment.classes')->insertGetId([
            'school_id' => $this->schoolId, 'academic_year_id' => $this->yearId, 'grade_level_id' => $grade, 'code' => $code,
            'name' => 'الأول', 'branch_id' => $branch, 'department_id' => $department,
        ] + $now);
        $section = fn (int $classId, string $letter): int => (int) DB::table('enrollment.sections')->insertGetId(['class_id' => $classId, 'code' => 'SEC-'.$letter, 'name' => $letter] + $now);
        $electricClass = $class($electric, 'CLS-E1');
        $mechanicClass = $class($mechanic, 'CLS-M1');
        $electricA = $section($electricClass, 'A');
        $mechanicA = $section($mechanicClass, 'A');
        $mechanicB = $section($mechanicClass, 'B');
        $enroll = function (int $student, int $classId, int $sectionId, int $department) use ($branch, $now): void {
            DB::table('enrollment.enrollments')->insert([
                'student_id' => $student, 'academic_year_id' => $this->yearId, 'school_id' => $this->schoolId, 'class_id' => $classId,
                'section_id' => $sectionId, 'effective_from' => now()->toDateString(), 'branch_id' => $branch, 'department_id' => $department,
            ] + $now);
        };
        $enroll($this->student('E-1'), $electricClass, $electricA, $electric);
        $enroll($this->student('M-A'), $mechanicClass, $mechanicA, $mechanic);
        $enroll($this->student('M-B'), $mechanicClass, $mechanicB, $mechanic);
        $this->student('NONE');

        $this->get('/id-codes?tab=students')->assertOk()->assertInertia(fn ($page) => $page
            ->where('total', 4)
            ->has('filterOptions.classes', 2)
            ->where('holders', fn ($rows): bool => collect($rows)->contains(fn ($row): bool => $row['name'] === 'طالب M-B'
                && $row['branch_name'] === 'الصناعي' && $row['department_name'] === 'الميكانيك'
                && $row['class_name'] === 'الأول' && $row['section_name'] === 'B')
                // A class with one section shows no letter (PD-029).
                && collect($rows)->contains(fn ($row): bool => $row['name'] === 'طالب E-1' && $row['section_name'] === null)));
        // «الأول» = both departments' classes; the department narrows it.
        $this->get("/id-codes?tab=students&class_id={$electricClass},{$mechanicClass}")->assertInertia(fn ($page) => $page->where('total', 3));
        $this->get("/id-codes?tab=students&department_id={$mechanic}&class_id={$electricClass},{$mechanicClass}")->assertInertia(fn ($page) => $page->where('total', 2));
        $this->get("/id-codes?tab=students&section_id={$mechanicB}")->assertInertia(fn ($page) => $page->where('total', 1)->where('holders.0.name', 'طالب M-B'));

        // A teacher matches when one of the year's assignments fits; the columns list every one.
        $teacher = $this->teacher('T-1');
        $this->teacher('T-2');
        $subject = (int) DB::table('curriculum.subjects')->insertGetId(['code' => 'SUB-T', 'name' => 'مادة', 'subject_type' => 1] + $now);
        foreach ([[$electric, $electricClass, $electricA], [$mechanic, $mechanicClass, $mechanicB]] as [$department, $classId, $sectionId]) {
            DB::table('teachers.teaching_assignments')->insert([
                'teacher_id' => $teacher, 'school_id' => $this->schoolId, 'academic_year_id' => $this->yearId, 'subject_id' => $subject,
                'branch_id' => $branch, 'department_id' => $department, 'class_id' => $classId, 'section_id' => $sectionId,
                'effective_from' => now()->toDateString(),
            ] + $now);
        }
        $this->get("/id-codes?tab=teachers&department_id={$electric}")->assertInertia(fn ($page) => $page
            ->where('total', 1)
            ->where('holders.0.department_name', fn ($names): bool => str_contains((string) $names, 'الكهرباء') && str_contains((string) $names, 'الميكانيك'))
            ->where('holders.0.section_name', 'B'));
        // Electricity + section B: no single assignment has both.
        $this->get("/id-codes?tab=teachers&department_id={$electric}&section_id={$mechanicB}")->assertInertia(fn ($page) => $page->where('total', 0));
        $this->get('/id-codes?tab=duties')->assertInertia(fn ($page) => $page->where('filterOptions', null));
    }

    #[Test]
    public function the_teachers_page_code_buttons_go_through_the_registry(): void
    {
        $this->manager();
        (new SecurityPermissionSeeder)->grantTeachersManager($this->user, $this->schoolId);
        $this->category(2, 'المدرسون', 'T');
        $teacher = $this->teacher('OLD-T');
        $this->write('post', '/id-codes/issue', ['kind' => 'teachers', 'target' => 'selected', 'ids' => [$teacher]])->assertSessionHasNoErrors();
        $issued = (string) DB::table('teachers.teachers')->where('id', $teacher)->value('employee_code');

        // «تعيين رقم جديد» on the teachers page: a registry code with the category's letter; the issued one is replaced.
        $this->from('/teachers')->write('post', '/teachers/'.$teacher.'/new-code')->assertSessionHas('success');
        $drawn = (string) DB::table('teachers.teachers')->where('id', $teacher)->value('employee_code');
        $this->assertTrue(IdCodeGenerator::follows($drawn, 'T'));
        $history = $this->codesOf(2, $teacher);
        $this->assertCount(2, $history);
        $this->assertSame([2, 1], array_map(fn ($row): int => (int) $row->status, $history));
        $this->assertSame($issued, $history[1]->previous_code);
        $this->assertSame($drawn, $history[1]->code);

        // «تغيير الرقم» (typed): recorded too, so «الأرقام التعريفية» shows the same code as the teachers page.
        $this->withHeader('X-School-Id', (string) $this->schoolId)
            ->postJson('/api/v1/teachers/'.$teacher.'/change-employee-code', ['employee_code' => 'tman-0001'], ['X-Idempotency-Key' => 'typed-1'])
            ->assertOk();
        $this->assertSame('TMAN-0001', DB::table('teachers.teachers')->where('id', $teacher)->value('employee_code'));
        $history = $this->codesOf(2, $teacher);
        $this->assertCount(3, $history);
        $this->assertSame('TMAN-0001', $history[2]->code);
        $this->assertSame(1, (int) $history[2]->status);
        $this->assertSame(1, DB::table('security.id_codes')->where('holder_type', 2)->where('holder_id', $teacher)->where('status', 1)->count());
        $this->get('/id-codes?tab=teachers')->assertInertia(fn ($page) => $page
            ->where('holders', fn ($rows): bool => collect($rows)->contains(fn ($row): bool => $row['id'] === $teacher && $row['code'] === 'TMAN-0001' && $row['state'] === 'current')));

        // A code once given is never given again — not even by typing it.
        $this->withHeader('X-School-Id', (string) $this->schoolId)
            ->postJson('/api/v1/teachers/'.$teacher.'/change-employee-code', ['employee_code' => $issued], ['X-Idempotency-Key' => 'typed-2'])
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'teachers.employee_code_taken');
    }

    #[Test]
    public function issuing_for_those_without_a_code_skips_teachers_holding_an_older_code(): void
    {
        $this->manager();
        $this->category(2, 'المدرسون', 'T');
        $legacy = $this->teacher('LEGACY-T');
        $none = $this->teacher('NONE-T');
        DB::table('teachers.teachers')->where('id', $none)->update(['employee_code' => null]);

        $this->write('post', '/id-codes/issue', ['kind' => 'teachers', 'target' => 'missing'], 'missing-t')->assertSessionHasNoErrors();
        $this->assertSame('LEGACY-T', DB::table('teachers.teachers')->where('id', $legacy)->value('employee_code'));
        $this->assertCount(0, $this->codesOf(2, $legacy));
        $this->assertTrue(IdCodeGenerator::follows((string) DB::table('teachers.teachers')->where('id', $none)->value('employee_code'), 'T'));
        $this->assertCount(1, $this->codesOf(2, $none));

        // The same request again (retry), or a fresh one, issues nothing new: the teacher now holds a code.
        $this->write('post', '/id-codes/issue', ['kind' => 'teachers', 'target' => 'missing'], 'missing-t')->assertSessionHasNoErrors();
        $this->write('post', '/id-codes/issue', ['kind' => 'teachers', 'target' => 'missing'], 'missing-t2')->assertSessionHasNoErrors();
        $this->assertCount(1, $this->codesOf(2, $none));
        $this->assertCount(0, $this->codesOf(2, $legacy));
    }

    #[Test]
    public function teachers_get_t_codes_and_their_account_code_follows_while_the_username_stays(): void
    {
        $this->manager();
        $this->category(2, 'المدرسون', 'T');
        $teacher = $this->teacher('LEGACY-1');
        $userId = (int) DB::table('users')->insertGetId([
            'name' => 'مدرس', 'username' => 'legacy-1', 'staff_code' => 'LEGACY-1', 'password' => 'x', 'status' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('teachers.teachers')->where('id', $teacher)->update(['user_id' => $userId]);

        $this->write('post', '/id-codes/issue', ['kind' => 'teachers', 'target' => 'all'])->assertSessionHasNoErrors();
        $code = (string) DB::table('teachers.teachers')->where('id', $teacher)->value('employee_code');
        $this->assertTrue(IdCodeGenerator::follows($code, 'T'));
        $this->assertSame($code, DB::table('users')->where('id', $userId)->value('staff_code'));
        $this->assertSame('legacy-1', DB::table('users')->where('id', $userId)->value('username'));

        // «إلغاء الرقم»: the code ends (revoked); the list shows it as ended.
        $this->write('post', '/id-codes/revoke', ['kind' => 'teachers', 'ids' => [$teacher]])->assertSessionHasNoErrors();
        $this->assertSame(3, (int) $this->codesOf(2, $teacher)[0]->status);
        $this->get('/id-codes?tab=teachers&state=ended')->assertOk()->assertInertia(fn ($page) => $page
            ->where('total', 1)
            ->where('holders.0.id', $teacher));

        // «للمنتهية صلاحيتهم» gives it a new one.
        $this->write('post', '/id-codes/issue', ['kind' => 'teachers', 'target' => 'expired'])->assertSessionHasNoErrors();
        $this->assertCount(2, $this->codesOf(2, $teacher));
    }

    #[Test]
    public function a_duty_gets_its_own_lettered_code_which_ends_with_the_duty(): void
    {
        $this->manager();
        $this->category(2, 'المدرسون', 'T');
        $head = $this->category(3, 'رئيس القسم', 'H', 4);
        $teacher = $this->teacher('TQ2Z-K7M3');

        $this->get('/id-codes?tab=duties')->assertOk()->assertInertia(fn ($page) => $page
            ->where('people', fn ($people): bool => collect($people)->contains(fn ($p): bool => $p['type'] === 'teacher' && $p['id'] === $teacher)));
        $this->write('post', '/id-codes/duties', [
            'category_id' => $head, 'person_type' => 'teacher', 'person_id' => $teacher,
            'title' => 'رئيس قسم الحاسوب', 'effective_from' => now()->format('Y-m-d'), 'issue_code' => true,
        ])->assertSessionHasNoErrors();
        $duty = (int) DB::table('security.staff_duties')->where('teacher_id', $teacher)->value('id');
        $codes = $this->codesOf(3, $duty);
        $this->assertCount(1, $codes);
        $this->assertStringStartsWith('H', $codes[0]->code);

        // «البطاقات التعريفية للمناصب والواجبات» (2026-12-18): the same read as the tab, with the posts to filter by.
        $this->get('/id-codes/duties/cards')->assertOk()->assertInertia(fn ($page) => $page
            ->component('id-codes/duty-cards')
            ->has('cards', 1)
            ->where('cards.0.id', $duty)
            ->where('cards.0.code', $codes[0]->code)
            ->where('cards.0.state', 'current')
            ->where('cards.0.detail', 'رئيس قسم الحاسوب')
            ->where('categories', fn ($list): bool => collect($list)->pluck('id')->all() === [$head]));
        // The teacher keeps their own teacher's code: one person, two codes for two roles.
        $this->assertSame('TQ2Z-K7M3', DB::table('teachers.teachers')->where('id', $teacher)->value('employee_code'));

        // The same duty twice is refused; ending it ends its code.
        $this->write('post', '/id-codes/duties', [
            'category_id' => $head, 'person_type' => 'teacher', 'person_id' => $teacher, 'effective_from' => now()->format('Y-m-d'),
        ])->assertSessionHasErrors(['id_codes' => 'idcodes.duty_exists']);
        $this->write('post', "/id-codes/duties/{$duty}/end", ['effective_to' => now()->format('Y-m-d')])->assertSessionHasNoErrors();
        $this->assertSame(5, (int) $this->codesOf(3, $duty)[0]->end_reason);
        $this->assertNotNull(DB::table('security.staff_duties')->where('id', $duty)->value('effective_to'));
    }

    #[Test]
    public function the_daily_run_ends_codes_whose_time_is_over(): void
    {
        $this->manager();
        $this->category(1, 'الطلاب', 'S', 2, 1);
        $student = $this->student('OLD-X');
        $this->write('post', '/id-codes/issue', ['kind' => 'students', 'target' => 'selected', 'ids' => [$student]])->assertSessionHasNoErrors();
        $code = $this->codesOf(1, $student)[0];
        $this->assertNotNull($code->valid_until);

        $handler = app(ExpireIdCodesHandler::class);
        $this->assertSame(0, $handler->handle(new ExpireIdCodesCommand($this->schoolId, now()->format('Y-m-d'), 'exp-today'))->count);
        $later = (new \DateTimeImmutable((string) $code->valid_until))->modify('+1 day')->format('Y-m-d');
        $this->get('/id-codes?tab=students&state=current')->assertOk()->assertInertia(fn ($page) => $page->where('total', 1));
        $this->assertSame(1, $handler->handle(new ExpireIdCodesCommand($this->schoolId, $later, 'exp-later'))->count);
        $this->assertSame(4, (int) $this->codesOf(1, $student)[0]->status);
    }

    #[Test]
    public function a_large_run_goes_to_the_queue_and_issues_every_code(): void
    {
        Queue::fake();
        $this->manager();
        $this->category(1, 'الطلاب', 'S');
        for ($i = 0; $i < 101; $i++) {
            $this->student('BULK-'.$i);
        }

        $this->write('post', '/id-codes/issue', ['kind' => 'students', 'target' => 'all'], 'bulk-1')
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'flash.idCodes.queued');
        $this->assertSame(0, DB::table('security.id_codes')->where('school_id', $this->schoolId)->count());
        Queue::assertPushed(IssueIdCodesJob::class, function ($job): bool {
            app()->call([$job, 'handle']);

            return $job->command->inline;
        });
        $this->assertSame(101, DB::table('security.id_codes')->where('school_id', $this->schoolId)->where('status', 1)->count());
    }

    #[Test]
    public function the_administrative_assistant_manages_codes(): void
    {
        $this->manager();
        $this->category(1, 'الطلاب', 'S');
        $student = $this->student('OLD-AA');
        $assistant = User::factory()->create();
        (new SecurityPermissionSeeder)->assignRole($assistant, 'administrative_assistant', $this->schoolId);
        $this->actingAs($assistant)->withSession(['current_school_id' => $this->schoolId]);

        $this->get('/id-codes?tab=settings')->assertOk()->assertInertia(fn ($page) => $page->where('authorization.can_manage', true));
        $this->write('post', '/id-codes/issue', ['kind' => 'students', 'target' => 'selected', 'ids' => [$student]])->assertSessionHasNoErrors();
        $this->assertCount(1, $this->codesOf(1, $student));
    }

    #[Test]
    public function a_viewer_cannot_issue_and_a_stranger_sees_nothing(): void
    {
        $this->manager();
        $viewer = User::factory()->create();
        (new SecurityPermissionSeeder)->assignRole($viewer, 'idcodes_viewer', $this->schoolId);
        $this->actingAs($viewer)->withSession(['current_school_id' => $this->schoolId]);
        $this->get('/id-codes')->assertOk()->assertInertia(fn ($page) => $page->where('authorization.can_manage', false));
        $this->write('post', '/id-codes/issue', ['kind' => 'students', 'target' => 'all'])->assertForbidden();

        $stranger = User::factory()->create();
        (new SecurityPermissionSeeder)->assignRole($stranger, 'student_manager', $this->schoolId);
        $this->actingAs($stranger)->withSession(['current_school_id' => $this->schoolId]);
        $this->get('/id-codes')->assertForbidden();
    }
}
