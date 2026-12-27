<?php
namespace App\Repositories\Eloquent;

use App\Models\TripSubstitution;
use App\Repositories\Interfaces\TripSubstitutionRepositoryInterface;

/** Limited to trips of the operator's own (not removed) buses. */
class TripSubstitutionRepository implements TripSubstitutionRepositoryInterface
{
    private const RELATIONS = ['trip.bus', 'trip.route.origin', 'trip.route.destination', 'substituteBus'];

    protected function owned(int $operatorId)
    {
        return TripSubstitution::with(self::RELATIONS)
            ->whereHas('trip.bus', fn ($q) => $q->where('operator_id', $operatorId));
    }

    public function upcoming(int $operatorId, string $fromDate)
    {
        return $this->owned($operatorId)->whereDate('date', '>=', $fromDate)->orderBy('date')->orderBy('id')->get();
    }

    public function onDate(int $operatorId, string $date)
    {
        return $this->owned($operatorId)->with('substituteBus.crew')->whereDate('date', $date)->get();
    }

    public function find(int $operatorId, int $id)
    {
        return $this->owned($operatorId)->find($id);
    }

    public function existsFor(int $tripId, string $date): bool
    {
        return TripSubstitution::where('trip_id', $tripId)->whereDate('date', $date)->exists();
    }

    public function create(array $data)
    {
        return TripSubstitution::create($data)->load(self::RELATIONS);
    }

    public function deleteForBus(int $busId, string $fromDate): void
    {
        TripSubstitution::where('substitute_bus_id', $busId)->whereDate('date', '>=', $fromDate)->get()->each->delete();
    }
}
