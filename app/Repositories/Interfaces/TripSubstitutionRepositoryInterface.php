<?php
namespace App\Repositories\Interfaces;

interface TripSubstitutionRepositoryInterface
{
    public function upcoming(int $operatorId, string $fromDate);
    public function onDate(int $operatorId, string $date);
    public function find(int $operatorId, int $id);
    public function existsFor(int $tripId, string $date): bool;
    public function create(array $data);
    public function deleteForBus(int $busId, string $fromDate): void;
}
