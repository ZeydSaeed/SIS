<?php

namespace App\Http\Middleware;

use App\Application\Portal\Commands\ResumePortalDeviceCommand;
use App\Application\Portal\Commands\ResumePortalDeviceHandler;
use App\Application\Portal\Contracts\PortalDirectoryPort;
use App\Database\SchemaHelper;
use App\Domain\Portal\ValueObjects\PortalKind;
use App\Http\Support\PortalSession;
use App\Security\Audit\Contracts\SecurityAuditLoggerInterface;
use App\Security\Audit\SecurityEventType;
use App\Security\Context\SchoolContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * «البوابات الأكاديمية» (PD-038) — `portal:{student|teacher},{guest|holder}` on the /p/{school}/{kind} routes.
 *
 * 1. The link's school (an active school by its code, else 404) becomes the request's school context and the
 *    database's `app.current_school_id`, so every read below runs under that school's row-level security.
 * 2. The portal is open when this browser's session holds it AND its code is still the holder's active code; else a
 *    remembered device opens it (validator rotated, the new cookie sent back).
 * 3. `holder` routes need an open portal (else the sign-in page); `guest` routes (the sign-in page) go to the portal's
 *    page when it is already open.
 */
final class PortalGate
{
    public function __construct(
        private readonly PortalDirectoryPort $directory,
        private readonly SchoolContext $schoolContext,
        private readonly ResumePortalDeviceHandler $resume,
        private readonly SecurityAuditLoggerInterface $securityAudit,
    ) {}

    public function handle(Request $request, Closure $next, string $kindSlug, string $mode = 'holder'): Response
    {
        $kind = PortalKind::fromSlug($kindSlug);
        $school = $this->directory->schoolByCode((string) $request->route('school'));
        abort_if($kind === null || $school === null, 404);

        $this->schoolContext->set($school['id']);
        if (SchemaHelper::isPostgreSql()) {
            DB::statement("SELECT set_config('app.current_school_id', ?, false)", [(string) $school['id']]);
        }
        $request->attributes->set('portal.school', $school);
        $request->attributes->set('portal.kind', $kind);

        $cookie = null;
        $holder = $this->openHolder($request, $school, $kind, $cookie);
        $response = match (true) {
            $mode === 'guest' && $holder !== null => redirect(PortalSession::path($school, $kind).'/home'),
            $mode !== 'guest' && $holder === null => redirect(PortalSession::path($school, $kind)),
            default => $next($request),
        };
        // The page's own cookie wins (a sign-in with «تذكّر هذا الجهاز» after a stale cookie was dropped here).
        $ownCookie = array_filter($response->headers->getCookies(), static fn ($c): bool => $c->getName() === PortalSession::cookieName($kind));
        if ($cookie !== null && $ownCookie === []) {
            $response->headers->setCookie($cookie);
        }

        return $response;
    }

    /**
     * @param  array{id: int, code: string, name: string}  $school
     *
     * @param-out Cookie|null  $cookie
     */
    private function openHolder(Request $request, array $school, PortalKind $kind, mixed &$cookie): ?int
    {
        $open = PortalSession::get($request, $school, $kind);
        if ($open !== null) {
            // DEC-088: the committee desk also needs a membership in force today (ended = the desk closes at once).
            if ($this->directory->isActiveCode($school['id'], $kind, $open['code'], $open['holder'])
                && $this->directory->admits($school['id'], $kind, $open['holder'])) {
                $request->attributes->set('portal.holder', $open['holder']);

                return $open['holder'];
            }
            PortalSession::forget($request, $school, $kind);
            $request->session()->flash('portal_notice', 'portal.code_changed');
        }

        $value = $request->cookie(PortalSession::cookieName($kind));
        if (! is_string($value) || $value === '') {
            return null;
        }
        $result = $this->resume->handle(new ResumePortalDeviceCommand($school['id'], $kind, $value));
        if ($result->failed() || $result->holderId === null || $result->codeId === null
            || ! $this->directory->admits($school['id'], $kind, $result->holderId)) {
            $cookie = PortalSession::forgetCookie($school, $kind);
            if ($result->error() === 'portal.code_changed') {
                $request->session()->flash('portal_notice', 'portal.code_changed');
            }

            return null;
        }
        $request->session()->regenerate();
        PortalSession::put($request, $school, $kind, $result->holderId, $result->codeId);
        $cookie = PortalSession::deviceCookie($school, $kind, (string) $result->deviceCookie, $result->rememberDays);
        $request->attributes->set('portal.holder', $result->holderId);
        $this->securityAudit->record(SecurityEventType::LoginSuccess, 'portal.'.$kind->slug().'.open', 'success', null,
            $kind->slug().':'.$result->holderId, ['via' => 'device', 'school_id' => $school['id']]);

        return $result->holderId;
    }
}
