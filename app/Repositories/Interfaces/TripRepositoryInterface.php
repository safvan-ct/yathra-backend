<?php

namespace App\Repositories\Interfaces;

use App\Models\Trip;

interface TripRepositoryInterface
{
    public function paginate(array $filters = [], int $perPage = 15);
    public function find(int $id);
    public function create(array $data);
    public function update(int $id, array $data);
    public function delete(int $id);

    public function existsDuplicate(int $busId, int $routeId, string $departureTime, int|array|null $excludeId = null): bool;
    public function hasOverlap(int $busId, string $departureTime, string $arrivalTime, int|array|null $excludeId = null, ?Trip $plan = null): bool;
    public function existsDepotDuplicate(int $depotId, int $routeId, string $departureTime, Trip $plan, int|array|null $excludeId = null): bool;

    public function tripBusesByWaitTime(int $from, int $to);
    public function tripBusesWithoutWait(int $from, int $to);
    public function tripsAtStation(int $stationId);
}
