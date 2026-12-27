<?php
namespace App\Repositories\Interfaces;

interface FleetEntryRepositoryInterface
{
    public function between(int $operatorId, string $from, string $to, ?int $busId = null);

    public function find(int $operatorId, int $id);

    public function create(array $data);

    public function collectionOn(int $operatorId, string $date): float;

    public function busesWithCollection(int $operatorId, string $date): array;

    public function hasCollectionBefore(int $operatorId, string $date): bool;
}
