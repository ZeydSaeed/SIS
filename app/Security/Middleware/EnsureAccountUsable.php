<?php

namespace App\Security\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * «المستخدمون» (2026-12-09): a signed-in account that was stopped is signed out at its next request (whatever way it
 * signed in — password, passkey, remember-me); an account that must change its password reaches only the password
 * page (and signing out) until it does.
 */
final class EnsureAccountUsable
{
    /** The routes an account that must change its password may still open. */
    private const PASSWORD_ROUTES = ['security.edit', 'user-password.update', 'logout', 'password.confirm', 'password.confirmation', 'two-factor.login'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user instanceof User) {
            return $next($request);
        }
        if ((int) ($user->getAttribute('status') ?? 1) !== 1) {
            Auth::guard('web')->logout();
            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            return $request->expectsJson()
                ? response()->json(['message' => 'هذا الحساب موقوف.', 'error_code' => 'users.account_inactive'], 403)
                : redirect()->route('login')->with('status', 'هذا الحساب موقوف. راجع مدير النظام لتفعيله.');
        }
        if ($user->getAttribute('must_change_password') === true && ! $request->routeIs(...self::PASSWORD_ROUTES) && ! $request->is('api/*')) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'يجب تغيير كلمة المرور أولًا.', 'error_code' => 'users.password_change_required'], 409);
            }

            return redirect()->route('security.edit')->with('toast', ['type' => 'warning', 'message' => 'users.flash.must_change_password']);
        }

        return $next($request);
    }
}
