<?php
namespace App\Services\Fleet;

use App\Models\Bus;
use App\Models\TripDayStatus;
use App\Models\TripSubstitution;
use App\Repositories\Interfaces\TripSubstitutionRepositoryInterface;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** A replacement bus for one trip on one date. */
class SubstitutionService
{
    public function __construct(
        protected TripSubstitutionRepositoryInterface $substitutions,
        protected FleetDayService $day
    ) {}

    public function upcoming(int $operatorId)
    {
        return $this->substitutions->upcoming($operatorId, today()->toDateString());
    }

    public function create(int $operatorId, int $userId, array $data): TripSubstitution
    {
        return DB::transaction(function () use ($operatorId, $userId, $data) {
            $this->day->lock($operatorId);
            $bus = Bus::where('operator_id', $operatorId)->find($data['substitute_bus_id']);
            if (! $bus || ! $bus->is_active) {
                $this->fail('substitute_bus_id', 'Pick one of your active buses.');
            }

            $date = Carbon::createFromFormat('Y-m-d', $data['date'])->startOfDay();
            $row  = $this->day->tripsOn($operatorId, $date)->first(fn ($r) => $r['trip']->id === (int) $data['trip_id']);

            if (! $row) {
                $this->fail('trip_id', 'This trip does not run on that date.');
            }
            $trip = $row['trip'];

            if ($row['status'] === TripDayStatus::CANCELLED) {
                $this->fail('trip_id', 'This trip is cancelled on that date.');
            }
            if ($this->day->isOver($row, $date)) {
                $this->fail('date', 'This trip is already over today. Pick a later date.');
            }
            if ($this->substitutions->existsFor($trip->id, $data['date'])) {
                $this->fail('trip_id', 'This trip already has a replacement bus on that date. Cancel it first.');
            }
            if ($bus->id === $trip->bus_id) {
                $this->fail('substitute_bus_id', 'Pick a different bus from the usual one.');
            }

            $this->day->refuseIfBusy($operatorId, $bus, $trip, $date, 'substitute_bus_id');

            return $this->substitutions->create([
                'trip_id'           => $trip->id,
                'substitute_bus_id' => $bus->id,
                'date'              => $data['date'],
                'reason'            => $data['reason'],
                'created_by'        => $userId,
            ]);
        });
    }

    public function cancel(int $operatorId, int $id): bool
    {
        return DB::transaction(function () use ($operatorId, $id) {
            $this->day->lock($operatorId);
            $swap = $this->substitutions->find($operatorId, $id);
            if (! $swap) {
                return false;
            }

            // The usual bus runs again: refuse when the trip is over or that bus is needed elsewhere.
            $row = $this->day->tripsOn($operatorId, $swap->date)->first(fn ($r) => $r['trip']->id === $swap->trip_id);
            if ($row) {
                if ($this->day->isOver($row, $swap->date)) {
                    $this->fail('date', 'This trip is already over.');
                }
                $this->day->refuseIfBusy($operatorId, $swap->trip->bus, $swap->trip, $swap->date, 'date');
            }

            return (bool) $swap->delete();
        });
    }

    protected function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => [$message]]);
    }
}
