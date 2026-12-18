<?php

namespace App\Http\Support;

use App\Domain\Portal\ValueObjects\PortalKind;
use App\Domain\Portal\ValueObjects\PortalScope;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Cookie as SymfonyCookie;

/**
 * «البوابات الأكاديمية» (PD-038): where an opened portal is kept — a key of the browser's session per school and
 * portal (separate from any staff sign-in in the same browser) — and the remember-device cookie, scoped to the
 * portal's own path. Holds no rule: who may open what is decided by the Portal handlers.
 */
final class PortalSession
{
    /** @param  array{id: int, code: string, name: string}  $school */
    public static function key(array $school, PortalKind $kind): string
    {
        return 'portal.'.$school['id'].'.'.$kind->slug();
    }

    /**
     * @param  array{id: int, code: string, name: string}  $school
     * @return array{holder: int, code: int}|null
     */
    public static function get(Request $request, array $school, PortalKind $kind): ?array
    {
        $value = $request->session()->get(self::key($school, $kind));

        return is_array($value) && isset($value['holder'], $value['code'])
            ? ['holder' => (int) $value['holder'], 'code' => (int) $value['code']]
            : null;
    }

    /** @param  array{id: int, code: string, name: string}  $school */
    public static function put(Request $request, array $school, PortalKind $kind, int $holderId, int $codeId): void
    {
        $request->session()->put(self::key($school, $kind), ['holder' => $holderId, 'code' => $codeId]);
    }

    /** @param  array{id: int, code: string, name: string}  $school */
    public static function forget(Request $request, array $school, PortalKind $kind): void
    {
        $request->session()->forget(self::key($school, $kind));
    }

    public static function cookieName(PortalKind $kind): string
    {
        return (string) config('portals.device_cookie', 'sis_portal_device_').$kind->slug();
    }

    /** @param  array{id: int, code: string, name: string}  $school */
    public static function path(array $school, PortalKind $kind): string
    {
        return '/p/'.rawurlencode($school['code']).'/'.$kind->slug();
    }

    /** @param  array{id: int, code: string, name: string}  $school */
    public static function deviceCookie(array $school, PortalKind $kind, string $value, int $days): SymfonyCookie
    {
        return Cookie::make(self::cookieName($kind), $value, $days * 1440, self::path($school, $kind), null, config('session.secure'), true, false, 'lax');
    }

    /** @param  array{id: int, code: string, name: string}  $school */
    public static function forgetCookie(array $school, PortalKind $kind): SymfonyCookie
    {
        return Cookie::forget(self::cookieName($kind), self::path($school, $kind));
    }

    /**
     * The public link of a portal: the configured address when set, else the local path on this server — restricted to
     * a group when `scope` is given (PD-040: `?b=&d=&c=&s=`).
     */
    public static function link(string $schoolCode, PortalKind $kind, ?PortalScope $scope = null): string
    {
        $query = $scope === null || $scope->isEmpty() ? '' : '?'.http_build_query($scope->toQuery());
        $configured = config('portals.links.'.$kind->slug());
        if (is_string($configured) && trim($configured) !== '') {
            return rtrim(trim($configured), '/').$query;
        }
        $base = config('portals.base_url');
        $root = is_string($base) && trim($base) !== '' ? rtrim(trim($base), '/') : rtrim((string) url('/'), '/');

        return $root.'/p/'.rawurlencode($schoolCode).'/'.$kind->slug().$query;
    }
}
