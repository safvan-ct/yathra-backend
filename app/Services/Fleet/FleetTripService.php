<?php
namespace App\Services\Fleet;

use App\Models\Bus;
use App\Models\Trip;
use App\Services\TripService;
use Illuminate\Validation\ValidationException;

/** Trips of an owner's own buses. Time, overlap and duplicate rules stay in TripService. */
class FleetTripService
{
    private const RELATIONS = ['bus', 'route.origin', 'route.destination'];

    public function __construct(protected TripService $tripService) {}

    public function list(int $operatorId, array $filters = [], int $perPage = 15)
    {
        return $this->owned($operatorId)
            ->when($filters['bus_id'] ?? null, fn ($q, $id) => $q->where('bus_id', (int) $id))
            ->orderBy('departure_time')->orderBy('id')
            ->paginate($perPage);
    }

    public function create(int $operatorId, array $data): Trip
    {
        $this->check($operatorId, $data);

        return $this->tripService->create($data)->load(self::RELATIONS);
    }

    public function update(int $operatorId, int $id, array $data): ?Trip
    {
        if (! $this->owned($operatorId)->find($id)) {
            return null;
        }
        $this->check($operatorId, $data);
        $this->tripService->update($id, $data);

        return $this->owned($operatorId)->find($id);
    }

    public function delete(int $operatorId, int $id): bool
    {
        return $this->owned($operatorId)->find($id) ? (bool) $this->tripService->delete($id) : false;
    }

    protected function owned(int $operatorId)
    {
        return Trip::with(self::RELATIONS)->whereHas('bus', fn ($q) => $q->where('operator_id', $operatorId));
    }

    protected function check(int $operatorId, array $data): void
    {
        if (isset($data['bus_id']) && ! Bus::where('operator_id', $operatorId)->whereKey($data['bus_id'])->exists()) {
            throw ValidationException::withMessages(['bus_id' => ['Pick one of your buses.']]);
        }
        if (isset($data['days_of_week']) && ! array_filter($data['days_of_week'])) {
            throw ValidationException::withMessages(['days_of_week' => ['Pick at least one day the trip runs.']]);
        }
        if (isset($data['departure_time'], $data['arrival_time']) && $data['arrival_time'] <= $data['departure_time']) {
            throw ValidationException::withMessages(['arrival_time' => ['The end time must be later than the start time, before midnight.']]);
        }
    }
}
