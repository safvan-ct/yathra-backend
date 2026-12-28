<?php
namespace App\Http\Middleware;

use App\Models\User;
use App\Services\SecurityEventService;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Depot endpoints: an active User with a "fleet" token whose account an admin has linked to an
 * active depot of an active operator. Controllers then use $request->user()->depot.
 */
class EnsureDepotStaff
{
    public function __construct(protected SecurityEventService $events) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $user->is_active && $user->tokenCan('fleet')) {
            if ($user->depot?->is_active && $user->depot->operator?->is_active) {
                return $next($request);
            }

            throw new AuthorizationException('Your account is not linked to a depot.');
        }

        $this->events->record(SecurityEventService::FORBIDDEN, null, ['actor' => class_basename($user), 'actor_id' => $user?->getKey(), 'needs' => 'depot']);

        throw new AuthorizationException('You do not have permission to perform this action');
    }
}
