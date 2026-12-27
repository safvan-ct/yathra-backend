<?php
namespace App\Repositories\Interfaces;

interface BusServiceRecordRepositoryInterface
{
    public function paginate(int $operatorId, ?int $busId = null, int $perPage = 15);

    public function reminders(int $operatorId);

    public function find(int $operatorId, int $id);

    public function create(array $data);
}
