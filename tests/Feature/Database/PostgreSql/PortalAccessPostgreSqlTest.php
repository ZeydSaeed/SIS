<?php

namespace Tests\Feature\Database\PostgreSql;

use App\Domain\Portal\Services\PortalCodeNormalizer;
use App\Domain\Portal\ValueObjects\PortalSettings;
use App\Models\User;
use App\Support\Ops\OpsWorkspaceBootstrap;
use Database\Seeders\SecurityPermissionSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\Database\PostgreSqlIntegrationTestCase;

/**
 * «البوابات الأكاديمية» (PD-038): the student and teacher portals open with the ID code alone (any typed form), only
 * for the active code of an active holder of that portal's kind; one answer for every wrong code; the wrong-code
 * limits; «تذكّر هذا الجهاز» (rotated on use, a copied cookie dies, a changed code closes it); the page shows only
 * its own holder; the staff links page and its settings behind their permissions; device rows never deleted.
 */
final class PortalAccessPostgreSqlTest extends PostgreSqlIntegrationTestCase
{
    private int $schoolId;

    private string $schoolCode;

    private int $yearId;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $user = User::factory()->create();
        config(['security.ops_bootstrap_enabled' => true]);
        $context = app(OpsWorkspaceBootstrap::class)->bootstrapFor($user);
        $this->schoolId = (int) $context['school_id'];
        $this->yearId = (int) $context['academic_year_id'];
        $this->schoolCode = (string) DB::table('organization.schools')->where('id', $this->schoolId)->value('code');
        (new SecurityPermissionSeeder)->run();
        (new SecurityPermissionSeeder)->assignRole($user, 'idcodes_manager', $this->schoolId);
        $this->manager = $user;
    }

    private function category(int $kind, string $prefix): int
    {
        $existing = DB::table('security.id_code_categories')->where('school_id', $this->schoolId)->where('kind', $kind)->where('status', 1)->value('id');

        return $existing !== null ? (int) $existing : (int) DB::table('security.id_code_categories')->insertGetId([
            'school_id' => $this->schoolId, 'kind' => $kind, 'name' => 'k'.$kind, 'prefix' => $prefix,
        ]);
    }

    private function code(int $kind, int $holderId, string $code, int $status = 1): int
    {
        return (int) DB::table('security.id_codes')->insertGetId([
            'school_id' => $this->schoolId, 'category_id' => $this->category($kind, $kind === 1 ? 'S' : 'T'),
            'holder_type' => $kind, 'holder_id' => $holderId, 'code' => $code, 'status' => $status,
            'ended_at' => $status === 1 ? null : now(), 'end_reason' => $status === 1 ? null : 1,
        ]);
    }

    private function student(string $code, string $name = 'طالب البوابة'): int
    {
        $id = (int) DB::table('students.students')->insertGetId([
            'school_id' => $this->schoolId, 'student_code' => $code, 'first_name' => 'S', 'last_name' => $code,
            'full_name' => $name, 'gender' => 1, 'birth_date' => '2012-01-01', 'status' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->code(1, $id, $code);

        return $id;
    }

    private function teacher(string $code): int
    {
        $id = (int) DB::table('teachers.teachers')->insertGetId([
            'employee_code' => $code, 'first_name' => 'T', 'last_name' => $code, 'full_name' => 'مدرس البوابة',
            'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('teachers.teacher_schools')->insert([
            'teacher_id' => $id, 'school_id' => $this->schoolId, 'academic_year_id' => $this->yearId, 'is_primary' => true,
        ]);
        $this->code(2, $id, $code);

        return $id;
    }

    private function url(string $kind, string $tail = ''): string
    {
        return '/p/'.$this->schoolCode.'/'.$kind.$tail;
    }

    #[Test]
    public function the_code_is_read_in_any_typed_form(): void
    {
        $this->assertSame('SK7M-Q2XZ', PortalCodeNormalizer::normalize('sk7m q2xz'));
        $this->assertSame('SK7M-Q2XZ', PortalCodeNormalizer::normalize(' SK7M_Q2XZ '));
        $this->assertSame('S234-5678', PortalCodeNormalizer::normalize('s٢٣٤-۵٦٧٨'));
        $this->assertNull(PortalCodeNormalizer::normalize('12345678'));
        $this->assertNull(PortalCodeNormalizer::normalize('SK7M-Q2X'));
        $this->assertNull(PortalCodeNormalizer::normalize(str_repeat('A', 70)));

        $this->assertSame(365, PortalSettings::defaults()->rememberDays);
        $this->assertSame(730, PortalSettings::fromArray(['remember_days' => 99999])->rememberDays);
        $this->assertSame(1, PortalSettings::fromArray(['attempts_per_minute' => 0])->attemptsPerMinute);
    }

    #[Test]
    public function a_student_opens_the_own_page_with_the_code_alone(): void
    {
        $this->student('SK7M-Q2XZ', 'أحمد علي');
        $other = $this->student('SA2B-C3DE', 'طالب آخر');

        $this->get($this->url('student'))->assertOk()->assertInertia(fn ($page) => $page
            ->component('portal/sign-in')->where('open', true)->where('rememberDays', 365)->where('portal.kind', 'student'));
        $this->get('/p/NO-SUCH-SCHOOL/student')->assertNotFound();

        // The page is closed without the code; the code opens it in lower case and without the dash.
        $this->get($this->url('student', '/home'))->assertRedirect($this->url('student'));
        $this->post($this->url('student'), ['code' => 'sk7mq2xz'])->assertRedirect($this->url('student', '/home'));
        $this->get($this->url('student', '/home'))->assertOk()->assertInertia(fn ($page) => $page
            ->component('portal/home')
            ->where('profile.name', 'أحمد علي')
            ->where('profile.code', 'SK7M-Q2XZ')
            ->missing('profile.national_id'));

        // Nothing in the address can switch to another student: the holder comes from the opened portal only.
        $this->get($this->url('student', '/home').'?student_id='.$other)->assertInertia(fn ($page) => $page->where('profile.name', 'أحمد علي'));

        // The open sign-in page goes straight to the page; signing out closes it.
        $this->get($this->url('student'))->assertRedirect($this->url('student', '/home'));
        $this->post($this->url('student', '/logout'))->assertRedirect($this->url('student'));
        $this->get($this->url('student', '/home'))->assertRedirect($this->url('student'));
    }

    #[Test]
    public function every_wrong_code_gets_the_same_answer(): void
    {
        $this->student('SK7M-Q2XZ');
        $this->teacher('TK7M-Q2XZ');
        $student = $this->student('SOLD-CODE');
        DB::table('security.id_codes')->where('code', 'SOLD-CODE')->update(['status' => 2, 'ended_at' => now(), 'end_reason' => 1]);

        foreach (['SNOT-HERE', 'TK7M-Q2XZ', 'SOLD-CODE', 'not a code'] as $wrong) {
            $this->flushSession();
            $this->from($this->url('student'))->post($this->url('student'), ['code' => $wrong])
                ->assertRedirect($this->url('student'))
                ->assertSessionHasErrors(['code' => 'هذا الرقم التعريفي غير معروف.']);
        }
        // A teacher's code opens only the teachers' portal.
        $this->post($this->url('teacher'), ['code' => 'TK7M-Q2XZ'])->assertRedirect($this->url('teacher', '/home'));
        $this->get($this->url('teacher', '/home'))->assertOk()->assertInertia(fn ($page) => $page->where('profile.name', 'مدرس البوابة'));
        $this->assertGreaterThan(0, $student);
    }

    #[Test]
    public function wrong_codes_are_limited_per_address(): void
    {
        $this->student('SK7M-Q2XZ');
        DB::table('organization.page_settings')->insert([
            'school_id' => $this->schoolId, 'key' => 'portals',
            'settings' => json_encode(['attempts_per_minute' => 2, 'attempts_per_hour' => 20]),
        ]);
        for ($i = 0; $i < 2; $i++) {
            $this->post($this->url('student'), ['code' => 'SNOT-HERE'])->assertSessionHasErrors(['code' => 'هذا الرقم التعريفي غير معروف.']);
        }
        // The right code is refused too while the address is blocked.
        $this->post($this->url('student'), ['code' => 'SK7M-Q2XZ'])->assertSessionHasErrors('code');
        $this->assertStringContainsString('محاولات كثيرة', (string) session('errors')->first('code'));
    }

    #[Test]
    public function a_closed_portal_refuses_before_any_code_is_checked(): void
    {
        $this->student('SK7M-Q2XZ');
        DB::table('organization.page_settings')->insert([
            'school_id' => $this->schoolId, 'key' => 'portals', 'settings' => json_encode(['students_open' => false]),
        ]);
        $this->get($this->url('student'))->assertInertia(fn ($page) => $page->where('open', false));
        $this->post($this->url('student'), ['code' => 'SK7M-Q2XZ'])->assertSessionHasErrors(['code' => 'دخول الطلاب مغلق حاليًا.']);
    }

    #[Test]
    public function a_remembered_device_opens_the_page_until_the_code_changes(): void
    {
        $studentId = $this->student('SK7M-Q2XZ');
        $cookieName = 'sis_portal_device_student';

        $response = $this->post($this->url('student'), ['code' => 'SK7M-Q2XZ', 'remember' => '1']);
        $first = (string) $response->getCookie($cookieName)?->getValue();
        $this->assertMatchesRegularExpression('/^[a-f0-9]{24}\.[a-f0-9]{40}$/', $first);
        $this->assertSame(1, DB::table('security.portal_devices')->where('holder_id', $studentId)->whereNull('revoked_at')->count());
        $expires = (string) DB::table('security.portal_devices')->where('holder_id', $studentId)->value('expires_at');
        $this->assertEqualsWithDelta(now()->addDays(365)->getTimestamp(), strtotime($expires), 120);

        // A new browser session with the cookie opens the page; the validator is rotated.
        $this->flushSession();
        $resumed = $this->withCookie($cookieName, $first)->get($this->url('student', '/home'));
        $resumed->assertOk()->assertInertia(fn ($page) => $page->component('portal/home'));
        $second = (string) $resumed->getCookie($cookieName)?->getValue();
        $this->assertNotSame($first, $second);
        $this->assertSame(substr($first, 0, 24), substr($second, 0, 24));

        // The old (copied) value no longer works, and using it revokes the device.
        $this->flushSession();
        $this->withCookie($cookieName, $first)->get($this->url('student', '/home'))->assertRedirect($this->url('student'));
        $this->assertSame(4, (int) DB::table('security.portal_devices')->where('holder_id', $studentId)->value('revoke_reason'));

        // A fresh device, then the student's code is replaced: the device and the open session both close.
        $this->flushSession();
        $third = (string) $this->post($this->url('student'), ['code' => 'SK7M-Q2XZ', 'remember' => '1'])->getCookie($cookieName)?->getValue();
        DB::table('security.id_codes')->where('code', 'SK7M-Q2XZ')->update(['status' => 2, 'ended_at' => now(), 'end_reason' => 1]);
        $this->code(1, $studentId, 'SNEW-CODE');
        $this->get($this->url('student', '/home'))->assertRedirect($this->url('student'));
        $this->flushSession();
        $this->withCookie($cookieName, $third)->get($this->url('student', '/home'))->assertRedirect($this->url('student'));
        $this->assertSame(2, (int) DB::table('security.portal_devices')->where('holder_id', $studentId)->whereNotNull('revoked_at')->orderByDesc('id')->value('revoke_reason'));

        // The new code opens it again. Device rows are history: never deleted.
        $this->post($this->url('student'), ['code' => 'SNEW-CODE'])->assertRedirect($this->url('student', '/home'));
        $this->expectException(QueryException::class);
        DB::table('security.portal_devices')->where('holder_id', $studentId)->delete();
    }

    #[Test]
    public function the_links_page_and_its_settings_need_their_permissions(): void
    {
        $this->student('SK7M-Q2XZ');
        $this->actingAs($this->manager)->withSession(['current_school_id' => $this->schoolId]);

        $this->get('/portals')->assertOk()->assertInertia(fn ($page) => $page
            ->component('portals/index')
            ->where('canManage', true)
            ->where('settings.remember_days', 365)
            // Student, teacher and (DEC-088) the committee desk.
            ->has('portals', 3)
            ->where('portals.2.kind', 'committee')
            ->where('portals.0.kind', 'student')
            ->where('portals.0.codes', 1)
            ->where('portals.0.link', url('/p/'.$this->schoolCode.'/student')));

        $this->withHeader('X-Idempotency-Key', 'portals-test-1')->put('/portals/settings', [
            'students_open' => true, 'teachers_open' => false, 'remember_days' => 180, 'attempts_per_minute' => 3, 'attempts_per_hour' => 30,
        ])->assertSessionHas('success', 'flash.portals.saved');
        $saved = json_decode((string) DB::table('organization.page_settings')->where('school_id', $this->schoolId)->where('key', 'portals')->value('settings'), true);
        $this->assertSame(180, $saved['remember_days']);
        $this->assertFalse($saved['teachers_open']);
        $this->withHeader('X-Idempotency-Key', 'portals-test-2')->put('/portals/settings', ['remember_days' => 9999])->assertSessionHasErrors('remember_days');

        // A viewer of the ID codes sees the page but cannot change the settings.
        // (Not the workspace bootstrap: it gives every manager role.)
        $viewer = User::factory()->create();
        (new SecurityPermissionSeeder)->assignRole($viewer, 'idcodes_viewer', $this->schoolId);
        $this->actingAs($viewer)->withSession(['current_school_id' => $this->schoolId]);
        $this->get('/portals')->assertOk()->assertInertia(fn ($page) => $page->where('canManage', false));
        $this->withHeader('X-Idempotency-Key', 'portals-test-3')->put('/portals/settings', [
            'students_open' => true, 'teachers_open' => true, 'remember_days' => 1, 'attempts_per_minute' => 1, 'attempts_per_hour' => 1,
        ])->assertForbidden();

        // Someone without the ID codes sees nothing.
        $stranger = User::factory()->create();
        (new SecurityPermissionSeeder)->assignRole($stranger, 'student_viewer', $this->schoolId);
        $this->actingAs($stranger)->withSession(['current_school_id' => $this->schoolId]);
        $this->get('/portals')->assertForbidden();
    }
}
