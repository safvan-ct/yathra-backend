<?php
namespace App\Http\Middleware;

use App\Http\Resources\ApiResponse;
use App\Services\SecurityEventService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Requires the X-App-Key header on API calls when API_APP_KEY_REQUIRED=true.
 * Several keys can be active at once (API_APP_KEYS=a,b) so a key can be rotated.
 * The key in a web/mobile app is not secret: this filters casual bots and scrapers,
 * it is not authentication.
 */
class RequireAppKey
{
    public function __construct(protected SecurityEventService $events) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! config('security.app_key.required') || $request->isMethod('OPTIONS')) {
            return $next($request);
        }

        $sent = (string) $request->header(config('security.app_key.header'), '');

        foreach (config('security.app_key.keys') as $key) {
            if ($sent !== '' && hash_equals($key, $sent)) {
                return $next($request);
            }
        }

        $this->events->record(SecurityEventService::INVALID_APP_KEY, null, [], 60);

        // 403, not 401: the caller's login is fine, the client is not.
        return ApiResponse::error('This client is not allowed to use the API.', null, 403);
    }
}
