<?php
namespace App\Http\Middleware;

use App\Models\User;
use App\Services\SecurityEventService;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bus owner endpoints: an active User with a "fleet" token whose account an admin
 * has linked to an active operator. Controllers then use $request->user()->operator_id.
 */
class EnsureFleetOwner
{
    public function __construct(protected SecurityEventService $events) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $user->is_active && $user->tokenCan('fleet')) {
            if ($user->operator_id && $user->operator?->is_active) {
                return $next($request);
            }

            throw new AuthorizationException('Your account is not linked to a bus operator yet.');
        }

        $this->events->record(SecurityEventService::FORBIDDEN, null, ['actor' => class_basename($user), 'actor_id' => $user?->getKey(), 'needs' => 'fleet']);

        throw new AuthorizationException('You do not have permission to perform this action');
    }
}
