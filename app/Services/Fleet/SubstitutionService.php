<?php
namespace App\Services\Fleet;

use App\Models\Bus;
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
            // Lock the replacement bus so two requests cannot book it for the same time.
            $bus = Bus::where('operator_id', $operatorId)->lockForUpdate()->find($data['substitute_bus_id']);
            if (! $bus || ! $bus->is_active) {
                $this->fail('substitute_bus_id', 'Pick one of your active buses.');
            }

            $date = Carbon::createFromFormat('Y-m-d', $data['date'])->startOfDay();
            $rows = $this->day->tripsOn($operatorId, $date);
            $row  = $rows->first(fn ($r) => $r['trip']->id === (int) $data['trip_id']);

            if (! $row) {
                $this->fail('trip_id', 'This trip does not run on that date.');
            }
            $trip = $row['trip'];

            if ($trip->status === 'Cancelled') {
                $this->fail('trip_id', 'This trip is cancelled.');
            }
            if ($date->isToday() && $trip->arrival_time <= now()->format('H:i:s')) {
                $this->fail('date', 'This trip is already over today. Pick a later date.');
            }
            if ($this->substitutions->existsFor($trip->id, $data['date'])) {
                $this->fail('trip_id', 'This trip already has a replacement bus on that date. Cancel it first.');
            }
            if ($bus->id === $trip->bus_id) {
                $this->fail('substitute_bus_id', 'Pick a different bus from the usual one.');
            }

            $busy = $rows->first(fn ($r) => $r['bus']->id === $bus->id
                && $r['trip']->status !== 'Cancelled'
                && $trip->departure_time < $r['trip']->arrival_time
                && $trip->arrival_time > $r['trip']->departure_time);
            if ($busy) {
                $this->fail('substitute_bus_id', "{$bus->bus_number} is on another trip at that time ("
                    . substr($busy['trip']->departure_time, 0, 5) . '–' . substr($busy['trip']->arrival_time, 0, 5) . ').');
            }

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
        return (bool) $this->substitutions->find($operatorId, $id)?->delete();
    }

    protected function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => [$message]]);
    }
}
