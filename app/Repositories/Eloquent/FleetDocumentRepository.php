<?php
namespace App\Repositories\Eloquent;

use App\Models\FleetDocument;
use App\Repositories\Interfaces\FleetDocumentRepositoryInterface;

/** Papers of removed buses and staff are hidden; they come back with the bus. */
class FleetDocumentRepository implements FleetDocumentRepositoryInterface
{
    protected function owned(int $operatorId)
    {
        return FleetDocument::with(['bus', 'crewMember'])
            ->where('operator_id', $operatorId)
            ->where(fn ($q) => $q->whereHas('bus')->orWhereHas('crewMember'));
    }

    public function all(int $operatorId, ?int $busId = null)
    {
        return $this->owned($operatorId)
            ->when($busId, fn ($q) => $q->where('bus_id', $busId))
            ->orderBy('expires_on')->orderBy('id')->get();
    }

    public function find(int $operatorId, int $id)
    {
        return $this->owned($operatorId)->find($id);
    }

    public function existsFor(string $ownerColumn, int $ownerId, string $type): bool
    {
        return FleetDocument::where($ownerColumn, $ownerId)->where('type', $type)->exists();
    }

    public function create(array $data)
    {
        return FleetDocument::create($data)->load(['bus', 'crewMember']);
    }
}
