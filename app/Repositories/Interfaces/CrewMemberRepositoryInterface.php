<?php
namespace App\Repositories\Interfaces;

interface CrewMemberRepositoryInterface
{
    public function paginate(int $operatorId, array $filters = [], int $perPage = 15);
    public function find(int $operatorId, int $id);
    public function create(array $data);
    public function onBus(int $busId);
}
