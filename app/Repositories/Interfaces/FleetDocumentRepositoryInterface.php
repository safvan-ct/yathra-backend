<?php
namespace App\Repositories\Interfaces;

interface FleetDocumentRepositoryInterface
{
    public function all(int $operatorId, ?int $busId = null);

    public function find(int $operatorId, int $id);

    public function existsFor(string $ownerColumn, int $ownerId, string $type): bool;

    public function create(array $data);
}
