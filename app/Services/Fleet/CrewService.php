<?php
namespace App\Services\Fleet;

use App\Models\CrewMember;
use App\Repositories\Interfaces\CrewMemberRepositoryInterface;

class CrewService
{
    public function __construct(protected CrewMemberRepositoryInterface $crew) {}

    public function list(int $operatorId, array $filters = [], int $perPage = 15)
    {
        return $this->crew->paginate($operatorId, $filters, $perPage);
    }

    public function create(int $operatorId, array $data): CrewMember
    {
        return $this->crew->create(['operator_id' => $operatorId] + $data)->load('bus');
    }

    public function update(int $operatorId, int $id, array $data): ?CrewMember
    {
        $member = $this->crew->find($operatorId, $id);
        if (! $member) {
            return null;
        }

        $member->fill($data);
        // Off duty, or moved between driver and other staff: the old place on a bus no longer fits.
        $wasDriver = $member->getOriginal('role') === 'Driver';
        if (! $member->is_active || $member->isDriver() !== $wasDriver) {
            $member->bus_id = null;
        }
        $member->save();

        return $member->fresh('bus');
    }

    public function delete(int $operatorId, int $id): bool
    {
        $member = $this->crew->find($operatorId, $id);
        if (! $member) {
            return false;
        }

        $member->update(['bus_id' => null]);

        return (bool) $member->delete();
    }
}
