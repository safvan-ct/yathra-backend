<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ApiResponse;
use App\Http\Resources\LeaderboardResource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\UnauthorizedException;

class TrustController extends Controller
{
    public function profile(Request $request)
    {
        $user = $request->user();
        if (! $user || ! ($user instanceof User)) {
            throw new UnauthorizedException('Unauthorized');
        }

        return ApiResponse::success(['trust_score' => $user->trust_score, 'trust_level' => $user->trust_level]);
    }

    /** Top active users by trust score, plus the caller's own row. Never returns phone numbers. */
    public function leaderboard(Request $request)
    {
        $limit = max(1, min(50, (int) $request->query('limit', 20)));

        $top = User::query()
            ->where('is_active', true)
            ->select('id', 'name', 'trust_score as score')
            ->orderByDesc('trust_score')
            ->orderBy('id')
            ->limit($limit)
            ->get()
            ->values()
            ->each(fn ($row, $i) => $row->rank = $i + 1);

        $me = null;
        $user = $request->user();
        if ($user instanceof User && ! $top->contains('id', $user->id)) {
            $me = User::query()->select('id', 'name', 'trust_score as score')->find($user->id);
            $me->rank = User::where('is_active', true)->where('trust_score', '>', (int) $user->trust_score)->count() + 1;
        }

        return ApiResponse::success(LeaderboardResource::board($top, $me));
    }
}
