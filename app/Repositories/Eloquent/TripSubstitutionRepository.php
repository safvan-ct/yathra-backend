<?php
namespace App\Repositories\Eloquent;

use App\Models\TripSubstitution;
use App\Repositories\Interfaces\TripSubstitutionRepositoryInterface;
use App\Services\Fleet\FleetScope;

/** Limited to the (not removed) trips of the scope; onDate takes trip ids, the caller decides whose. */
class TripSubstitutionRepository implements TripSubstitutionRepositoryInterface
{
    private const RELATIONS = ['trip.bus', 'trip.route.origin', 'trip.route.destination', 'substituteBus'];

    protected function owned(FleetScope $scope)
    {
        return TripSubstitution::with(self::RELATIONS)->whereIn('trip_id', $scope->trips()->select('trips.id'));
    }

    public function upcoming(FleetScope $scope, string $fromDate)
    {
        return $this->owned($scope)->whereDate('date', '>=', $fromDate)->orderBy('date')->orderBy('id')->get();
    }

    public function onDate(array $tripIds, string $date)
    {
        return TripSubstitution::with('substituteBus.crew')->whereIn('trip_id', $tripIds)->whereDate('date', $date)->get();
    }

    public function find(FleetScope $scope, int $id)
    {
        return $this->owned($scope)->find($id);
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
