<?php
namespace App\Repositories\Eloquent;

use App\Models\BusServiceRecord;
use App\Repositories\Interfaces\BusServiceRecordRepositoryInterface;

class BusServiceRecordRepository implements BusServiceRecordRepositoryInterface
{
    protected function owned(int $operatorId)
    {
        return BusServiceRecord::with('bus')->where('operator_id', $operatorId);
    }

    public function paginate(int $operatorId, ?int $busId = null, int $perPage = 15)
    {
        return $this->owned($operatorId)
            ->when($busId, fn ($q) => $q->where('bus_id', $busId))
            ->orderByDesc('date')->orderByDesc('id')->paginate($perPage);
    }

    /** Per bus the newest service that has a next date; an older one is taken as done. Removed buses are left out. */
    public function reminders(int $operatorId)
    {
        return $this->owned($operatorId)->whereNotNull('next_due_on')
            ->whereHas('bus', fn ($q) => $q->whereNull('buses.deleted_at'))
            ->orderByDesc('date')->orderByDesc('id')->get()
            ->unique('bus_id')->sortBy('next_due_on')->values();
    }

    public function find(int $operatorId, int $id)
    {
        return $this->owned($operatorId)->find($id);
    }

    public function create(array $data)
    {
        return BusServiceRecord::create($data)->load('bus');
    }
}
