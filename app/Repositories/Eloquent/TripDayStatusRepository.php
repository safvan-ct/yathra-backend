<?php
namespace App\Repositories\Eloquent;

use App\Models\TripDayStatus;
use App\Repositories\Interfaces\TripDayStatusRepositoryInterface;

/** Takes trip ids: the caller decides whose trips they are. */
class TripDayStatusRepository implements TripDayStatusRepositoryInterface
{
    public function onDate(array $tripIds, string $date)
    {
        return TripDayStatus::whereIn('trip_id', $tripIds)->whereDate('date', $date)->get();
    }

    public function save(int $tripId, string $date, array $data)
    {
        $row = TripDayStatus::where('trip_id', $tripId)->whereDate('date', $date)->first()
            ?? new TripDayStatus(['trip_id' => $tripId, 'date' => $date]);
        $row->fill($data)->save();

        return $row;
    }

    public function delete(int $tripId, string $date): bool
    {
        return (bool) TripDayStatus::where('trip_id', $tripId)->whereDate('date', $date)->first()?->delete();
    }
}
