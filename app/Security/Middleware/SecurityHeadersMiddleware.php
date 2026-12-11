<?php

namespace App\Security\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

final class SecurityHeadersMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        // The nonce must exist before the view renders, so the Vite tags and the inline theme script carry it.
        $nonce = $this->cspEnabled() ? Vite::useCspNonce() : null;

        /** @var Response $response */
        $response = $next($request);

        foreach (config('security.headers', []) as $header => $value) {
            if (! $response->headers->has($header)) {
                $response->headers->set($header, $value);
            }
        }

        if ($nonce !== null && ! $response->headers->has('Content-Security-Policy')) {
            $response->headers->set('Content-Security-Policy', str_replace('{nonce}', $nonce, (string) config('security.csp.policy')));
        }

        if (app()->environment('production') && $request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }

    /** Off while the Vite dev server runs (another origin + HMR socket); on for built assets. */
    private function cspEnabled(): bool
    {
        return (bool) config('security.csp.enabled', true) && ! Vite::isRunningHot();
    }
}
