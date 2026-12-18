<?php

namespace App\Http\Controllers\Portal;

use App\Application\Portal\Commands\ForgetPortalDeviceCommand;
use App\Application\Portal\Commands\ForgetPortalDeviceHandler;
use App\Application\Portal\Commands\OpenPortalWithCodeCommand;
use App\Application\Portal\Commands\OpenPortalWithCodeHandler;
use App\Application\Portal\Contracts\PortalDeviceStorePort;
use App\Application\Portal\Contracts\PortalDirectoryPort;
use App\Application\Portal\Contracts\PortalSettingsStorePort;
use App\Domain\Portal\ValueObjects\PortalKind;
use App\Domain\Portal\ValueObjects\PortalScope;
use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\OpenPortalRequest;
use App\Http\Support\PortalSession;
use App\Security\Audit\Contracts\SecurityAuditLoggerInterface;
use App\Security\Audit\SecurityEventType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Inertia;
use Inertia\Response;

/**
 * «البوابات الأكاديمية» (PD-038): the sign-in page of a portal (the ID code alone), opening it, and signing out.
 * Thin: the PortalGate middleware has set the link's school; the handlers decide; wrong codes are counted per address
 * (a minute and an hour, the school's limits) and only failures count. Codes never reach the audit trail.
 */
final class PortalAccessController extends Controller
{
    public function __construct(
        private readonly SecurityAuditLoggerInterface $securityAudit,
        private readonly PortalSettingsStorePort $settings,
        private readonly PortalDeviceStorePort $devices,
        private readonly PortalDirectoryPort $directory,
    ) {}

    public function show(Request $request): Response
    {
        [$school, $kind] = $this->portal($request);
        $settings = $this->settings->get($school['id']);
        // PD-040: a link restricted to a group says which, and its form posts back to the same restricted address.
        $scope = PortalScope::fromQuery($request->query());

        return Inertia::render('portal/sign-in', [
            'scopeLabel' => $this->directory->scopeLabel($school['id'], $scope),
            'scopeQuery' => $scope->isEmpty() ? '' : '?'.http_build_query($scope->toQuery()),
            'portal' => $this->props($school, $kind),
            'open' => $settings->isOpen($kind),
            // No «تذكّر هذا الجهاز» box where it cannot be kept (the devices table not migrated on this server yet).
            'rememberDays' => $this->devices->isAvailable() ? $settings->rememberDays : 0,
            'notice' => $request->session()->get('portal_notice'),
        ]);
    }

    public function store(OpenPortalRequest $request, OpenPortalWithCodeHandler $handler): RedirectResponse
    {
        [$school, $kind] = $this->portal($request);
        $settings = $this->settings->get($school['id']);
        $limits = [
            'portal:'.$kind->slug().':m:'.$request->ip() => [$settings->attemptsPerMinute, 60],
            'portal:'.$kind->slug().':h:'.$request->ip() => [$settings->attemptsPerHour, 3600],
        ];
        foreach ($limits as $key => [$max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                $minutes = max(1, (int) ceil(RateLimiter::availableIn($key) / 60));
                $this->securityAudit->record(SecurityEventType::RateLimited, 'portal.'.$kind->slug().'.open', 'blocked', null, null, ['school_id' => $school['id']]);

                return back()->withErrors(['code' => "محاولات كثيرة. حاول مجدداً بعد {$minutes} دقيقة."]);
            }
        }

        $result = $handler->handle(new OpenPortalWithCodeCommand(
            $school['id'], $kind, (string) $request->validated('code'), $request->boolean('remember'), $request->userAgent(),
            PortalScope::fromQuery($request->query()),
        ));
        if ($result->failed() || $result->holderId === null || $result->codeId === null) {
            if ($result->error() !== 'portal.closed') {
                foreach ($limits as $key => [, $decay]) {
                    RateLimiter::hit($key, $decay);
                }
            }
            $this->securityAudit->record(SecurityEventType::LoginFailed, 'portal.'.$kind->slug().'.open', 'denied', null, null,
                ['school_id' => $school['id'], 'reason' => $result->error()]);

            return back()->withErrors(['code' => $result->error() === 'portal.closed'
                ? ($kind === PortalKind::Student ? 'دخول الطلاب مغلق حاليًا.' : 'دخول المدرسين مغلق حاليًا.')
                : 'هذا الرقم التعريفي غير معروف.']);
        }

        $request->session()->regenerate();
        PortalSession::put($request, $school, $kind, $result->holderId, $result->codeId);
        $this->securityAudit->record(SecurityEventType::LoginSuccess, 'portal.'.$kind->slug().'.open', 'success', null,
            $kind->slug().':'.$result->holderId, ['via' => 'code', 'remembered' => $result->deviceCookie !== null, 'school_id' => $school['id']]);
        $response = redirect(PortalSession::path($school, $kind).'/home');

        return $result->deviceCookie !== null
            ? $response->withCookie(PortalSession::deviceCookie($school, $kind, $result->deviceCookie, $result->rememberDays))
            : $response;
    }

    public function destroy(Request $request, ForgetPortalDeviceHandler $handler): RedirectResponse
    {
        [$school, $kind] = $this->portal($request);
        $cookie = $request->cookie(PortalSession::cookieName($kind));
        $handler->handle(new ForgetPortalDeviceCommand($school['id'], $kind, is_string($cookie) ? $cookie : null));
        $holder = $request->attributes->get('portal.holder');
        PortalSession::forget($request, $school, $kind);
        $request->session()->regenerateToken();
        $this->securityAudit->record(SecurityEventType::Logout, 'portal.'.$kind->slug().'.close', 'success', null,
            $holder === null ? null : $kind->slug().':'.$holder, ['school_id' => $school['id']]);

        return redirect(PortalSession::path($school, $kind))->withCookie(PortalSession::forgetCookie($school, $kind));
    }

    /** @return array{0: array{id: int, code: string, name: string}, 1: PortalKind} */
    private function portal(Request $request): array
    {
        $school = $request->attributes->get('portal.school');
        $kind = $request->attributes->get('portal.kind');
        abort_unless(is_array($school) && $kind instanceof PortalKind, 404);

        return [$school, $kind];
    }

    /**
     * @param  array{id: int, code: string, name: string}  $school
     * @return array{kind: string, school: string, path: string}
     */
    private function props(array $school, PortalKind $kind): array
    {
        return ['kind' => $kind->slug(), 'school' => $school['name'], 'path' => PortalSession::path($school, $kind)];
    }
}
