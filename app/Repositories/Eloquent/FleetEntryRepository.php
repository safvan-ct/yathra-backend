<?php
namespace App\Repositories\Eloquent;

use App\Models\FleetEntry;
use App\Repositories\Interfaces\FleetEntryRepositoryInterface;

class FleetEntryRepository implements FleetEntryRepositoryInterface
{
    protected function owned(int $operatorId)
    {
        return FleetEntry::with('bus')->where('operator_id', $operatorId);
    }

    protected function income(int $operatorId)
    {
        return $this->owned($operatorId)->where('type', 'income');
    }

    /** Newest day first. */
    public function between(int $operatorId, string $from, string $to, ?int $busId = null)
    {
        return $this->owned($operatorId)
            ->whereDate('date', '>=', $from)->whereDate('date', '<=', $to)
            ->when($busId, fn ($q) => $q->where('bus_id', $busId))
            ->orderByDesc('date')->orderByDesc('id')->get();
    }

    public function find(int $operatorId, int $id)
    {
        return $this->owned($operatorId)->find($id);
    }

    public function create(array $data)
    {
        return FleetEntry::create($data)->load('bus');
    }

    public function collectionOn(int $operatorId, string $date): float
    {
        return round((float) $this->income($operatorId)->whereDate('date', $date)->sum('amount'), 2);
    }

    public function busesWithCollection(int $operatorId, string $date): array
    {
        return $this->income($operatorId)->whereDate('date', $date)->pluck('bus_id')->all();
    }

    public function hasCollectionBefore(int $operatorId, string $date): bool
    {
        return $this->income($operatorId)->whereDate('date', '<', $date)->exists();
    }
}
