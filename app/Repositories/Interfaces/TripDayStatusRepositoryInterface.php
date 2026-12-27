<?php
namespace App\Repositories\Interfaces;

interface TripDayStatusRepositoryInterface
{
    public function onDate(array $tripIds, string $date);

    public function save(int $tripId, string $date, array $data);

    public function delete(int $tripId, string $date): bool;
}
