<?php
namespace App\Repositories\Interfaces;

use App\Services\Fleet\FleetScope;

interface TripSubstitutionRepositoryInterface
{
    public function upcoming(FleetScope $scope, string $fromDate);
    public function onDate(array $tripIds, string $date);
    public function find(FleetScope $scope, int $id);
    public function existsFor(int $tripId, string $date): bool;
    public function create(array $data);
    public function deleteForBus(int $busId, string $fromDate): void;
}
