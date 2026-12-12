<?php

namespace Tests\Scratch;

use App\Models\User;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Middleware\ThrottleRequestsWithRedis;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** QA Phase 11 — authorization / tenant sweep of every school-scoped GET route, on sis_e2e_qa only. Nothing persists. */
final class AuthzSweepTest extends TestCase
{
    #[Test]
    public function sweep(): void
    {
        $db = DB::connection()->getDatabaseName();
        $this->assertSame('sis_e2e_qa', $db, 'isolation: refusing to run on '.$db);

        $one = static function (string $sql): ?int {
            try {
                $v = DB::selectOne($sql);

                return $v === null ? null : (int) $v->id;
            } catch (\Throwable) {
                return null;
            }
        };
        $ids = [
            'student' => $one('SELECT id FROM students.students WHERE school_id = 1 ORDER BY id LIMIT 1'),
            'enrollment' => $one('SELECT id FROM enrollment.enrollments WHERE school_id = 1 ORDER BY id LIMIT 1'),
            'teacher' => $one('SELECT t.id FROM teachers.teachers t JOIN teachers.teacher_schools s ON s.teacher_id = t.id AND s.school_id = 1 ORDER BY t.id LIMIT 1'),
            'section' => $one('SELECT x.id FROM enrollment.sections x JOIN enrollment.classes c ON c.id = x.class_id AND c.school_id = 1 ORDER BY x.id LIMIT 1'),
            'class' => $one('SELECT id FROM enrollment.classes WHERE school_id = 1 ORDER BY id LIMIT 1'),
            'curriculum' => $one('SELECT id FROM curriculum.curricula WHERE school_id = 1 ORDER BY id LIMIT 1'),
            'subject' => $one('SELECT id FROM curriculum.subjects ORDER BY id LIMIT 1'),
            'specialization' => $one('SELECT id FROM vocational.specializations WHERE school_id = 1 ORDER BY id LIMIT 1'),
            'schedule' => $one('SELECT id FROM timetable.schedules WHERE school_id = 1 ORDER BY id LIMIT 1'),
            'session' => $one('SELECT id FROM attendance.sessions WHERE school_id = 1 ORDER BY id LIMIT 1'),
            'leaveRequest' => $one('SELECT id FROM leave.requests WHERE school_id = 1 ORDER BY id LIMIT 1'),
            'room' => $one('SELECT id FROM organization.rooms ORDER BY id LIMIT 1'),
            'department' => $one('SELECT id FROM organization.departments WHERE school_id = 1 ORDER BY id LIMIT 1'),
            'gradeLevel' => $one('SELECT id FROM academic.grade_levels ORDER BY id LIMIT 1'),
            'year' => $one('SELECT id FROM academic.academic_years WHERE is_current ORDER BY id LIMIT 1'),
            'application' => $one('SELECT id FROM admission.applications WHERE school_id = 1 ORDER BY id LIMIT 1'),
            'workshop' => $one('SELECT id FROM vocational.workshops WHERE school_id = 1 ORDER BY id LIMIT 1'),
            'assignment' => $one('SELECT id FROM teachers.teaching_assignments ORDER BY id LIMIT 1'),
            'period' => $one('SELECT id FROM timetable.periods ORDER BY id LIMIT 1'),
            'record' => $one('SELECT id FROM attendance.records ORDER BY id LIMIT 1'),
        ];

        $routes = [];
        foreach (json_decode((string) file_get_contents(getenv('SWEEP_ROUTES')), true) as $route) {
            $mw = $route['middleware'] ?? [];
            $write = getenv('SWEEP_WRITE') === '1';
            $method = $write ? (preg_match('/(POST|PUT|PATCH|DELETE)/', $route['method'], $mm) ? $mm[1] : null) : (str_starts_with($route['method'], 'GET') ? 'GET' : null);
            if ($method === null || ! in_array(getenv('SWEEP_MODE') === 'api' ? 'api' : 'web', $mw, true)
                || ! collect($mw)->contains(fn ($m) => str_contains($m, getenv('SWEEP_MODE') === 'api' ? 'SchoolContextMiddleware' : 'RequireSchoolContext'))) {
                continue;
            }
            preg_match_all('/\{(\w+)\??\}/', $route['uri'], $pm);
            $uri = preg_replace_callback('/\{(\w+)(\?)?\}/', static fn (array $m): string => (string) ($ids[$m[1]] ?? 1), $route['uri']);
            $routes[] = ['method' => $method, 'name' => $route['name'], 'uri' => '/'.ltrim($uri, '/'), 'params' => $pm[1]];
        }
        $personas = getenv('SWEEP_MODE') === 'api' ? ['admin_s1' => [1, 1], 'admin_s2_on_s1_ids' => [2, 2], 'admin_s2_forged_header_s1' => [2, 1], 'teacher_s1' => [4, 1], 'noroles_s1' => [5, 1]] : ['admin_s1' => [1, 1], 'admin_s2_on_s1_ids' => [2, 2], 'viewer_s1' => [3, 1], 'teacher_s1' => [4, 1], 'noroles_s1' => [5, 1]];
        $out = [];
        $this->withoutMiddleware([ThrottleRequests::class, ThrottleRequestsWithRedis::class]);
        foreach ($personas as $label => [$userId, $school]) {
            $user = User::query()->findOrFail($userId);
            foreach ($routes as $r) {
                DB::beginTransaction();
                $this->flushSession();
                if (getenv('SWEEP_MODE') === 'api') {
                    Sanctum::actingAs($user, ['*']);
                    $this->withHeaders(['X-School-Id' => (string) $school, 'Accept' => 'application/json']);
                } else {
                    $this->actingAs($user)->withSession(['current_school_id' => $school]);
                }
                $error = null;
                try {
                    $res = $this->call($r['method'], $r['uri'], [], [], [], $this->transformHeadersToServerVars($this->defaultHeaders ?? []));
                    $status = $res->getStatusCode();
                    $flash = null;
                    if ($res->baseResponse->isRedirection() || $r['method'] !== 'GET') {
                        $flash = ['errors' => session()->has('errors'), 'success' => session('success'), 'error' => session('error')];
                    }
                    if ($status >= 500 && $res->exception !== null) {
                        $error = get_class($res->exception).': '.mb_substr($res->exception->getMessage(), 0, 300);
                    }
                    $size = strlen((string) $res->getContent());
                } catch (\Throwable $e) {
                    $status = 'EXC';
                    $error = get_class($e).': '.mb_substr($e->getMessage(), 0, 300);
                    $size = 0;
                    $flash = null;
                }
                DB::rollBack();
                $out[] = ['persona' => $label, 'route' => $r['name'], 'uri' => $r['uri'], 'params' => $r['params'], 'method' => $r['method'], 'status' => $status, 'size' => $size, 'error' => $error, 'flash' => $flash ?? null];
                app('auth')->forgetGuards();
            }
        }
        file_put_contents(getenv('SWEEP_OUT'), json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $this->assertNotEmpty($out);
    }
}
