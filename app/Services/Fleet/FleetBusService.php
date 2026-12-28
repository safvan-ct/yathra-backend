<?php
namespace App\Services\Fleet;

use App\Models\Bus;
use App\Models\CrewMember;
use App\Repositories\Interfaces\CrewMemberRepositoryInterface;
use App\Repositories\Interfaces\TripSubstitutionRepositoryInterface;
use App\Services\BusService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** An owner's own buses. Every method takes the operator id; other operators' buses are "not found". */
class FleetBusService
{
    public function __construct(
        protected BusService $busService,
        protected CrewMemberRepositoryInterface $crew,
        protected TripSubstitutionRepositoryInterface $substitutions,
        protected FleetDayService $day
    ) {}

    public function list(int $operatorId, array $filters = [], int $perPage = 15)
    {
        $query = Bus::with('crew')->withCount('trips')->where('operator_id', $operatorId);

        if (! empty($filters['search']) && is_scalar($filters['search'])) {
            $search = (string) $filters['search'];
            $code   = preg_replace('/[^A-Z0-9]/', '', strtoupper($search)); // "kl10ab" also finds "KL 10 AB 1234"
            $query->where(fn ($q) => $q->where('bus_name', 'like', "%{$search}%")->orWhere('bus_number', 'like', "%{$search}%")
                ->when($code !== '', fn ($q) => $q->orWhere('bus_number_code', 'like', "%{$code}%")));
        }

        if (! empty($filters['free_for_trip'])) {
            $date = Carbon::createFromFormat('Y-m-d', $filters['date'])->startOfDay();
            $query->where('is_active', true)->whereNotIn('id', $this->day->unfitBusIds(FleetScope::owner($operatorId), (int) $filters['free_for_trip'], $date));
        }

        // Depot staff: that depot's home buses first. Owners never send it, so their order is unchanged.
        if (! empty($filters['depot_first'])) {
            $query->orderByRaw('CASE WHEN depot_id = ? THEN 0 ELSE 1 END', [(int) $filters['depot_first']]);
        }

        return $query->orderBy('bus_number')->orderBy('id')->paginate($perPage);
    }

    public function find(int $operatorId, int $id): ?Bus
    {
        return Bus::with('crew')->withCount('trips')->where('operator_id', $operatorId)->find($id);
    }

    public function create(int $operatorId, array $data): Bus
    {
        $data['operator_id'] = $operatorId;

        // bus_number_code stays unique after a soft delete, so a removed bus is brought back.
        $known = $this->sameNumber($data['bus_number']);
        if ($known && $known->trashed() && $known->operator_id === $operatorId) {
            return DB::transaction(function () use ($known, $data, $operatorId) {
                $known->restore();
                $this->busService->update($known->id, $data);

                return $this->find($operatorId, $known->id);
            });
        }
        $this->refuseTaken($known);

        return $this->find($operatorId, $this->busService->create($data)->id);
    }

    public function update(int $operatorId, int $id, array $data): ?Bus
    {
        if (! $this->find($operatorId, $id)) {
            return null;
        }

        if (isset($data['bus_number'])) {
            $known = $this->sameNumber($data['bus_number']);
            $this->refuseTaken($known && $known->id !== $id ? $known : null);
        }

        $this->busService->update($id, $data);

        return $this->find($operatorId, $id);
    }

    /** Removes the bus with its trips and coming replacements, and frees its crew. */
    public function delete(int $operatorId, int $id): bool
    {
        $bus = $this->find($operatorId, $id);
        if (! $bus) {
            return false;
        }

        DB::transaction(function () use ($bus) {
            $bus->trips()->get()->each->delete();
            $this->crew->onBus($bus->id)->each->update(['bus_id' => null]);
            $this->substitutions->deleteForBus($bus->id, today()->toDateString());
            $bus->delete();
        });

        return true;
    }

    /** One driver and one other crew member per bus. Someone on another bus is moved to this one. */
    public function assignCrew(int $operatorId, int $busId, ?int $driverId, ?int $staffId): ?Bus
    {
        if (! $this->find($operatorId, $busId)) {
            return null;
        }

        $picked = array_filter([
            'driver_id' => $this->pick($operatorId, $driverId, 'driver_id', true),
            'staff_id'  => $this->pick($operatorId, $staffId, 'staff_id', false),
        ]);

        DB::transaction(function () use ($busId, $picked) {
            $keep = array_map(fn ($c) => $c->id, $picked);
            $this->crew->onBus($busId)->whereNotIn('id', $keep)->each->update(['bus_id' => null]);
            foreach ($picked as $member) {
                $member->update(['bus_id' => $busId]);
            }
        });

        return $this->find($operatorId, $busId);
    }

    protected function pick(int $operatorId, ?int $id, string $field, bool $driver): ?CrewMember
    {
        if (! $id) {
            return null;
        }

        $member = $this->crew->find($operatorId, $id);
        if (! $member || ! $member->is_active) {
            throw ValidationException::withMessages([$field => ['This staff member is not available.']]);
        }
        if ($member->isDriver() !== $driver) {
            throw ValidationException::withMessages([$field => [$driver ? 'Pick someone whose role is Driver.' : 'Pick a conductor or cleaner.']]);
        }

        return $member;
    }

    protected function sameNumber(string $busNumber): ?Bus
    {
        return Bus::withTrashed()->where('bus_number_code', $this->busService->normalizeBusNumber($busNumber))->first();
    }

    protected function refuseTaken(?Bus $known): void
    {
        if ($known) {
            throw ValidationException::withMessages(['bus_number' => ['This bus is already registered in Yathra. Contact support to move it to your account.']]);
        }
    }
}
