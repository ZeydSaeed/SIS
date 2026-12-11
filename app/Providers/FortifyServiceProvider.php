<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Models\User;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureActions();
        $this->configureViews();
        $this->configureRateLimiting();
    }

    /**
     * Configure Fortify actions.
     */
    private function configureActions(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::createUsersUsing(CreateNewUser::class);

        // «المستخدمون» (2026-12-09): sign in with the email or the username (a teacher's account has no email); an
        // inactive account is refused with its reason (the wrong-password answer stays the same for both).
        Fortify::authenticateUsing(function (Request $request): ?User {
            $login = mb_strtolower(trim((string) $request->input(Fortify::username())));
            if ($login === '') {
                return null;
            }
            $hasUsername = Schema::hasColumn('users', 'username');
            $user = User::query()
                ->where(fn ($q) => $hasUsername
                    ? $q->whereRaw('LOWER(email) = ?', [$login])->orWhereRaw('LOWER(username) = ?', [$login])
                    : $q->whereRaw('LOWER(email) = ?', [$login]))
                ->first();
            if ($user === null) {
                // Same bcrypt cost as a real account, so the response time does not tell which logins exist.
                Hash::check((string) $request->input('password'), self::timingDummyHash());

                return null;
            }
            if (! Hash::check((string) $request->input('password'), $user->password)) {
                return null;
            }
            if ((int) ($user->getAttribute('status') ?? 1) !== 1) {
                throw ValidationException::withMessages([Fortify::username() => 'هذا الحساب موقوف. راجع مدير النظام لتفعيله.']);
            }

            return $user;
        });

        // The last sign-in of each account (any way: password, passkey, remember-me) for the users page.
        Event::listen(Login::class, static function (Login $event): void {
            if ($event->user instanceof User && Schema::hasColumn('users', 'last_login_at')) {
                DB::table('users')->where('id', $event->user->getAuthIdentifier())->update(['last_login_at' => now()]);
            }
        });
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::loginView(fn (Request $request) => Inertia::render('auth/login', [
            'canResetPassword' => Features::enabled(Features::resetPasswords()),
            'status' => $request->session()->get('status'),
        ]));

        Fortify::resetPasswordView(fn (Request $request) => Inertia::render('auth/reset-password', [
            'email' => $request->email,
            'token' => $request->route('token'),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]));

        Fortify::requestPasswordResetLinkView(fn (Request $request) => Inertia::render('auth/forgot-password', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::verifyEmailView(fn (Request $request) => Inertia::render('auth/verify-email', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::registerView(fn () => Inertia::render('auth/register', [
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]));

        Fortify::twoFactorChallengeView(fn () => Inertia::render('auth/two-factor-challenge'));

        Fortify::confirmPasswordView(fn () => Inertia::render('auth/confirm-password'));
    }

    /**
     * Configure rate limiting.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });

        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower($request->input(Fortify::username())).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });

        RateLimiter::for('passkeys', function (Request $request) {
            return Limit::perMinute(10)->by(
                ($request->input('credential.id') ?: $request->session()->getId()).'|'.$request->ip(),
            );
        });
    }

    /** A hash made once per process with the app's current hashing settings (never matches a real password). */
    private static function timingDummyHash(): string
    {
        static $hash = null;

        return $hash ??= Hash::make(bin2hex(random_bytes(16)));
    }
}
