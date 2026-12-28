<?php
namespace App\Services;

use App\Models\Bus;
use App\Models\CrewMember;
use App\Models\DepotSchedule;
use App\Models\Operator;
use App\Models\Trip;
use App\Models\TripSubstitution;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Moving buses between operators (admin panel). A bus keeps its trips. Things that belong to the
 * old operator stay there: its crew is taken off the bus, and its papers, service log and money
 * entries stay as the old operator's history. Buses in a depot's planning are not moved.
 */
class OperatorBusService
{
    public function __construct(protected BusService $buses) {}

    /** @return array{moved: string[], skipped: string[]} */
    public function move(array $busIds, Operator $to): array
    {
        if (! $to->is_active) {
            throw ValidationException::withMessages(['operator_id' => ['Turn this operator on before moving buses to it.']]);
        }

        $moved   = [];
        $skipped = [];
        $buses   = Bus::with('operator')->whereIn('id', array_unique(array_map('intval', $busIds)))->orderBy('bus_name')->get();

        foreach ($buses as $bus) {
            $label = trim($bus->bus_name . ' · ' . $bus->bus_number);

            if ($reason = $this->blocked($bus, $to)) {
                $skipped[] = "{$label} ({$reason})";
                continue;
            }

            DB::transaction(function () use ($bus) {
                // The old operator's crew and its upcoming "replacement bus" days no longer apply.
                CrewMember::where('bus_id', $bus->id)->get()->each->update(['bus_id' => null]);
                TripSubstitution::where('substitute_bus_id', $bus->id)->whereDate('date', '>=', today())->get()->each->delete();
            });
            $this->buses->update($bus->id, ['operator_id' => $to->id]); // audit row: Operator A → B
            $moved[] = $label;
        }

        return ['moved' => $moved, 'skipped' => $skipped];
    }

    protected function blocked(Bus $bus, Operator $to): ?string
    {
        if ($bus->operator_id === $to->id) {
            return 'already here';
        }
        if ($schedule = DepotSchedule::where('bus_id', $bus->id)->first()) {
            return "usual bus of depot schedule {$schedule->name}; change it there first";
        }
        if (Trip::where('bus_id', $bus->id)->whereNotNull('depot_id')->exists()) {
            return 'it runs depot trips; change them in the depot first';
        }

        return null;
    }
}
