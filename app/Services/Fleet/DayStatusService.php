<?php
namespace App\Services\Fleet;

use App\Models\TripDayStatus;
use App\Repositories\Interfaces\TripDayStatusRepositoryInterface;
use App\Repositories\Interfaces\TripSubstitutionRepositoryInterface;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Marks one trip late or cancelled on one date, and undoes it. False means: not a trip of this operator on that date. */
class DayStatusService
{
    public function __construct(
        protected TripDayStatusRepositoryInterface $statuses,
        protected TripSubstitutionRepositoryInterface $substitutions,
        protected FleetDayService $day
    ) {}

    public function save(int $operatorId, int $userId, int $tripId, array $data): bool
    {
        return DB::transaction(function () use ($operatorId, $userId, $tripId, $data) {
            $row = $this->row($operatorId, $tripId, $data['date']);
            if (! $row) {
                return false;
            }

            if ($data['status'] === TripDayStatus::LATE && $row['status'] === TripDayStatus::CANCELLED) {
                $this->fail('status', 'This trip is cancelled on that date. Undo that first.');
            }
            if ($data['status'] === TripDayStatus::CANCELLED) {
                $row['substitution']?->delete(); // nothing runs, so the replacement bus is free again
            }

            $this->statuses->save($tripId, $data['date'], [
                'status'        => $data['status'],
                'delay_minutes' => $data['delay_minutes'] ?? 0,
                'reason'        => $data['reason'] ?? null,
                'created_by'    => $userId,
            ]);

            return true;
        });
    }

    public function undo(int $operatorId, int $tripId, string $date): bool
    {
        return DB::transaction(function () use ($operatorId, $tripId, $date) {
            $row = $this->row($operatorId, $tripId, $date);
            if (! $row) {
                return false;
            }

            // While the trip was cancelled its bus may have been given to another trip.
            if ($row['status'] === TripDayStatus::CANCELLED) {
                $this->day->refuseIfBusy($operatorId, $row['bus'], $row['trip'], Carbon::parse($date), 'status');
            }

            return $this->statuses->delete($tripId, $date);
        });
    }

    protected function row(int $operatorId, int $tripId, string $date): ?array
    {
        $this->day->lock($operatorId);
        $day = Carbon::parse($date);
        $row = $this->day->tripsOn($operatorId, $day)->first(fn ($r) => $r['trip']->id === $tripId);
        if ($row && $this->day->isOver($row, $day)) {
            $this->fail('date', 'This trip is already over.');
        }

        return $row;
    }

    protected function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => [$message]]);
    }
}
