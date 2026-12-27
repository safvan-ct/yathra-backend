<?php
namespace App\Http\Middleware;

use App\Models\Staff;
use App\Services\SecurityEventService;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Validation\UnauthorizedException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Usage: ->middleware('permission:a,b'). Passes when the signed-in staff member has any of them.
 * Only Staff can pass: a mobile-user token is refused with 403 (not a 500).
 * API tokens must also carry the "staff" ability (session logins always do).
 */
class CheckPermission
{
    public function __construct(protected SecurityEventService $events) {}

    public function handle(Request $request, Closure $next, ...$permissions): Response
    {
        $user = $request->user();

        if (! $user) {
            throw new UnauthorizedException('Unauthorized');
        }

        if ($user instanceof Staff && $user->is_active && ($user->currentAccessToken() === null || $user->tokenCan('staff'))) {
            foreach ($permissions as $permission) {
                if ($user->hasPermission($permission)) {
                    return $next($request);
                }
            }
        }

        $this->events->record(SecurityEventService::FORBIDDEN, null, ['actor' => class_basename($user), 'actor_id' => $user->getKey(), 'needs' => implode(',', $permissions)]);

        throw new AuthorizationException('You do not have permission to perform this action');
    }
}
