<?php
namespace App\Repositories\Eloquent;

use App\Models\CrewMember;
use App\Repositories\Interfaces\CrewMemberRepositoryInterface;

/** Every lookup is limited to one operator, so an owner can never reach another owner's crew. */
class CrewMemberRepository implements CrewMemberRepositoryInterface
{
    public function paginate(int $operatorId, array $filters = [], int $perPage = 15)
    {
        $query = CrewMember::with('bus')->where('operator_id', $operatorId);

        if (! empty($filters['role']) && is_scalar($filters['role'])) {
            $query->where('role', (string) $filters['role']);
        }

        if (! empty($filters['search']) && is_scalar($filters['search'])) {
            $search = (string) $filters['search'];
            $query->where(fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%"));
        }

        return $query->orderBy('name')->orderBy('id')->paginate($perPage);
    }

    public function find(int $operatorId, int $id)
    {
        return CrewMember::with('bus')->where('operator_id', $operatorId)->find($id);
    }

    public function create(array $data)
    {
        return CrewMember::create($data);
    }

    public function onBus(int $busId)
    {
        return CrewMember::where('bus_id', $busId)->get();
    }
}
