<?php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Adds browser security headers to every response.
 * API responses also get a lock-down CSP and no-store caching for signed-in data.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $headers = $response->headers;
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');
        $headers->set('X-Frame-Options', $request->is('api/*') ? 'DENY' : 'SAMEORIGIN');
        $headers->remove('X-Powered-By');

        if ($request->is('api/*')) {
            $headers->set('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'");

            if ($request->bearerToken()) {
                $headers->set('Cache-Control', 'no-store, private');
            }
        }

        // Browsers ignore HSTS on plain http, so this is safe to send whenever FORCE_HTTPS is on
        // (also behind a TLS-terminating proxy where isSecure() would be false).
        if (config('security.force_https')) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }
}
