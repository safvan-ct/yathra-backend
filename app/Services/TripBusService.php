<?php
namespace App\Services;

use App\Models\Bus;
use App\Models\Trip;
use App\Models\TripSubstitution;
use Illuminate\Validation\ValidationException;

/**
 * "Change bus" on a bus's timetable (admin panel): hands weekly trips to another bus of the same
 * operator. Not for Government buses: their trips move through depots and schedules.
 * Each trip goes through TripService::update, so the new bus's clash rules apply one trip at a time.
 */
class TripBusService
{
    public function __construct(protected TripService $trips) {}

    /** @return array{moved: string[], skipped: string[]} */
    public function change(Bus $from, Bus $to, array $tripIds): array
    {
        $from->loadMissing('operator');
        $to->loadMissing('operator');
        $error = match (true) {
            $from->operator?->type === 'Government' || $to->operator?->type === 'Government' => 'Trips of Government buses move through depots and schedules.',
            $to->id === $from->id                                                            => 'Pick a different bus.',
            $to->operator_id !== $from->operator_id                                          => 'Pick a bus of ' . ($from->operator->name ?? 'the same operator') . '.',
            ! $to->is_active                                                                 => 'That bus is switched off. Switch it on first.',
            default                                                                          => null,
        };
        if ($error) {
            throw ValidationException::withMessages(['to_bus_id' => [$error]]);
        }

        $moved   = [];
        $skipped = [];
        $trips   = Trip::with(['route.origin', 'route.destination'])->where('bus_id', $from->id)
            ->whereIn('id', array_unique(array_map('intval', $tripIds)))->orderBy('departure_time')->get();

        foreach ($trips as $trip) {
            $label = substr((string) $trip->departure_time, 0, 5) . ' ' . ($trip->route?->origin?->name ?? '?') . ' → ' . ($trip->route?->destination?->name ?? '?');
            if ($trip->schedule_id || $trip->depot_id) {
                $skipped[] = "{$label}: part of a depot schedule";
                continue;
            }
            try {
                $this->trips->update($trip->id, ['bus_id' => $to->id]);
            } catch (ValidationException $e) {
                $skipped[] = $label . ': ' . lcfirst(rtrim((string) collect($e->errors())->flatten()->first(), '.'));
                continue;
            }
            // A bus cannot stand in for itself: drop upcoming days where the new bus was the replacement.
            TripSubstitution::where('trip_id', $trip->id)->where('substitute_bus_id', $to->id)
                ->whereDate('date', '>=', today())->delete();
            $moved[] = $label;
        }

        return ['moved' => $moved, 'skipped' => $skipped];
    }
}
