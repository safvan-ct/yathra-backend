<?php
namespace App\Services\Fleet;

use App\Models\Bus;
use App\Models\BusServiceRecord;
use App\Models\FleetEntry;
use App\Repositories\Interfaces\BusServiceRecordRepositoryInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Service log of an owner's buses. The cost of each service is kept as one expense in Money. */
class ServiceLogService
{
    public function __construct(protected BusServiceRecordRepositoryInterface $services) {}

    public function list(int $operatorId, ?int $busId = null, int $perPage = 15)
    {
        return $this->services->paginate($operatorId, $busId, $perPage);
    }

    public function create(int $operatorId, array $data): BusServiceRecord
    {
        if (! Bus::where('operator_id', $operatorId)->whereKey($data['bus_id'])->exists()) {
            throw ValidationException::withMessages(['bus_id' => ['Pick one of your buses.']]);
        }

        return DB::transaction(function () use ($operatorId, $data) {
            $service = $this->services->create(['operator_id' => $operatorId, 'cost' => $data['cost'] ?? 0] + $data);
            $this->syncCost($service);

            return $service;
        });
    }

    public function update(int $operatorId, int $id, array $data): ?BusServiceRecord
    {
        $service = $this->services->find($operatorId, $id);
        if (! $service) {
            return null;
        }

        return DB::transaction(function () use ($service, $data) {
            $service->update(['cost' => $data['cost'] ?? 0] + $data);
            $this->syncCost($service);

            return $service;
        });
    }

    public function delete(int $operatorId, int $id): bool
    {
        $service = $this->services->find($operatorId, $id);

        return $service && DB::transaction(function () use ($service) {
            $service->entry?->delete();

            return (bool) $service->delete();
        });
    }

    protected function syncCost(BusServiceRecord $service): void
    {
        $entry = $service->entry()->first();
        if ($service->cost <= 0) {
            $entry?->delete();

            return;
        }

        $values = [
            'operator_id' => $service->operator_id,
            'bus_id'      => $service->bus_id,
            'date'        => $service->date,
            'type'        => 'expense',
            'category'    => FleetEntry::SERVICE,
            'amount'      => $service->cost,
            'note'        => $service->work,
        ];
        $entry ? $entry->update($values) : $service->entry()->create($values);
    }
}
