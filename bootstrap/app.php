<?php

use App\Domain\Shared\Exceptions\SisDomainException;
use App\Http\Middleware\CorrelationIdMiddleware;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\HandleLocale;
use App\Http\Middleware\RequestTelemetryMiddleware;
use App\Security\Middleware\RequireSchoolContextMiddleware;
use App\Security\Middleware\SchoolContextMiddleware;
use App\Security\Middleware\SecurityHeadersMiddleware;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'locale', 'sidebar_state']);

        $middleware->api(prepend: [
            CorrelationIdMiddleware::class,
        ]);

        $middleware->api(append: [
            RequestTelemetryMiddleware::class,
            SecurityHeadersMiddleware::class,
            \App\Security\Middleware\EnforceRoutePermission::class,
        ]);

        $middleware->throttleApi('api');

        $middleware->alias([
            'require.school.context' => RequireSchoolContextMiddleware::class,
            // «البوابات الأكاديمية» (PD-038): the portals opened by the ID code (routes/portal.php).
            'portal.gate' => \App\Http\Middleware\PortalGate::class,
        ]);

        $middleware->web(append: [
            CorrelationIdMiddleware::class,
            // «المستخدمون» (2026-12-09): a stopped account is signed out; a forced password change comes first.
            \App\Security\Middleware\EnsureAccountUsable::class,
            SchoolContextMiddleware::class,
            HandleAppearance::class,
            HandleLocale::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            // Review 2026-12-11: the web pages had none of the hardening headers the API sends (no X-Frame-Options →
            // the whole app could be framed for clickjacking). Same config('security.headers') set as the API.
            SecurityHeadersMiddleware::class,
            // «المستخدمون والصلاحيات» (2026-12-09): each action's fine permission (PermissionCatalog::ROUTES).
            \App\Security\Middleware\EnforceRoutePermission::class,
            // «رئيس القسم» (PD-018, 2026-12-10): a user bound to departments sees only them.
            \App\Security\Middleware\EnforceDepartmentScope::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // QA-D-006: a route id of more digits than an int holds (/students/999999999999999999999) passes whereNumber
        // but cannot become the action's `int` parameter — a TypeError, i.e. HTTP 500. Such an id names no record: 404.
        $exceptions->map(function (\TypeError $e): \Throwable {
            $message = $e->getMessage();

            return str_contains($message, 'must be of type int, string given, called in') && str_contains($message, 'Dispatcher.php')
                ? new \Symfony\Component\HttpKernel\Exception\NotFoundHttpException('Not Found', $e)
                : $e;
        });

        // A write into a closed / archived academic year, refused by the database trigger `academic_year_lock`
        // (owner's request, 2026-12-13): the page's message instead of a 500, in every module.
        $exceptions->render(function (\Illuminate\Database\QueryException $exception, Request $request) {
            if (! str_contains($exception->getMessage(), 'academic.year_locked')) {
                return null;
            }
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json(['message' => 'The academic year is closed or archived.', 'error_code' => 'academic.year_locked'], 409);
            }

            return redirect()->back()->withInput()->with('error', 'academic.year_locked');
        });

        $exceptions->render(function (SisDomainException $exception, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                $status = match (true) {
                    str_contains($exception->errorCode(), 'not_found') => 404,
                    str_contains($exception->errorCode(), 'conflict') => 409,
                    default => 422,
                };

                return response()->json([
                    'message' => $exception->getMessage(),
                    'error_code' => $exception->errorCode(),
                ], $status);
            }

            if (str_contains($exception->errorCode(), 'not_found')) {
                abort(404, $exception->getMessage());
            }

            // Inertia ops pages: flash domain code so the UI can localize it.
            return redirect()
                ->back()
                ->withInput()
                ->with('error', $exception->errorCode());
        });

        $exceptions->render(function (DomainException $exception, Request $request) {
            if ($exception instanceof SisDomainException) {
                return null;
            }

            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'message' => $exception->getMessage(),
                    'error_code' => 'domain.error',
                ], 422);
            }

            return redirect()
                ->back()
                ->withInput()
                ->with('error', $exception->getMessage());
        });
    })->create();
