<?php

namespace App\Repositories\Eloquent;

use App\Models\User;
use App\Models\UserReward;
use App\Repositories\Interfaces\RewardRepositoryInterface;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class RewardRepository implements RewardRepositoryInterface
{
    public function getUserRewards(int $userId, int $perPage = 15): LengthAwarePaginator
    {
        return UserReward::with('suggestion')->where('user_id', $userId)->latest()->paginate($perPage);
    }

    public function getTotalPoints(int $userId): int
    {
        return UserReward::where('user_id', $userId)->sum('points');
    }

    public function create(array $data): UserReward
    {
        return UserReward::create($data);
    }

    public function existsForSource(int $sourceId): bool
    {
        return UserReward::where('source_id', $sourceId)->exists();
    }

    /**
     * Top active users by points (rank 1 = most), plus the given user's own row with
     * their rank when they are not in the top list. Rows: id, name, score, rank.
     */
    public function getLeaderboard(int $limit = 20, ?int $userId = null): array
    {
        $rewards = UserReward::query()->select('user_id', DB::raw('SUM(points) as total_points'))->groupBy('user_id');
        $base = fn () => User::query()
            ->where('users.is_active', true)
            ->leftJoinSub($rewards, 'rewards', fn ($join) => $join->on('users.id', '=', 'rewards.user_id'));

        $top = $base()
            ->select('users.id', 'users.name', DB::raw('COALESCE(rewards.total_points, 0) as score'))
            ->orderByDesc('score')
            ->orderBy('users.id')
            ->limit($limit)
            ->get()
            ->values()
            ->each(fn ($row, $i) => $row->rank = $i + 1);

        $me = null;
        if ($userId && ! $top->contains('id', $userId)) {
            $me = User::query()->select('id', 'name')->find($userId);
            if ($me) {
                $me->score = $this->getTotalPoints($userId);
                $me->rank = $base()->whereRaw('COALESCE(rewards.total_points, 0) > ?', [$me->score])->count() + 1;
            }
        }

        return ['top' => $top, 'me' => $me];
    }
}
