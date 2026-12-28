<?php
namespace App\Services\Fleet;

use App\Models\Bus;
use App\Models\BusServiceRecord;
use App\Models\TripDayStatus;
use App\Repositories\Interfaces\BusServiceRecordRepositoryInterface;
use App\Repositories\Interfaces\FleetDocumentRepositoryInterface;
use App\Repositories\Interfaces\FleetEntryRepositoryInterface;

/** Home of the owner app: today's numbers and what needs attention. */
class DashboardService
{
    public function __construct(
        protected FleetDayService $day,
        protected FleetDocumentRepositoryInterface $documents,
        protected BusServiceRecordRepositoryInterface $services,
        protected FleetEntryRepositoryInterface $entries,
        protected MoneyService $money
    ) {}

    public function get(int $operatorId): array
    {
        $today  = today();
        $rows   = $this->day->tripsOn(FleetScope::owner($operatorId), $today)->where('status', '!=', TripDayStatus::CANCELLED);
        $left   = $rows->reject(fn ($r) => $this->day->isOver($r, $today));
        $onRoad = $left->filter(fn ($r) => $today->copy()->setTimeFromTimeString($r['trip']->departure_time)->addMinutes($r['delay'])->lte(now()));

        $papers = $this->documents->all($operatorId)->groupBy(fn ($d) => $d->state());
        $paper  = fn ($d) => ($d->bus?->bus_number ?? $d->crewMember?->name) . ' ' . strtolower($d->type);
        $due    = $this->services->reminders($operatorId)->filter(fn ($s) => $s->next_due_on->lte(today()->addDays(BusServiceRecord::WARN_DAYS)));

        return [
            'buses'       => Bus::where('operator_id', $operatorId)->count(),
            'trips_today' => $rows->count(),
            'trips_left'  => $left->count(),
            'running'     => $onRoad->count(),
            'collection'  => $this->entries->collectionOn($operatorId, $today->toDateString()),
            'month'       => $this->money->monthTotals($operatorId, $today->format('Y-m')),
            'attention'   => array_values(array_filter([
                $this->item('no_driver', $this->busesWithoutDriver($operatorId, $rows)),
                $this->item('papers_expired', collect($papers->get('expired'))->map($paper)),
                $this->item('papers_ending', collect($papers->get('ending'))->map($paper)),
                $this->item('service_due', $due->map(fn ($s) => $s->bus->bus_number)),
                $this->item('collection_missing', $this->busesWithoutCollection($operatorId)),
            ])),
        ];
    }

    /** One line per topic: { type, count, name } where name is the first one. Null when there is nothing. */
    protected function item(string $type, $names): ?array
    {
        $names = collect($names)->values();

        return $names->isEmpty() ? null : ['type' => $type, 'count' => $names->count(), 'name' => $names->first()];
    }

    /** Buses that ran yesterday without a collection, once the owner has started to note collections. */
    protected function busesWithoutCollection(int $operatorId)
    {
        $yesterday = today()->subDay();
        if (! $this->entries->hasCollectionBefore($operatorId, today()->toDateString())) {
            return [];
        }
        $noted = $this->entries->busesWithCollection($operatorId, $yesterday->toDateString());

        return $this->day->tripsOn(FleetScope::owner($operatorId), $yesterday)
            ->where('status', '!=', TripDayStatus::CANCELLED)
            ->map(fn ($r) => $r['bus'])->unique('id')->whereNotIn('id', $noted)->pluck('bus_number');
    }

    /** Buses that have trips in the timetable, or replace another today, at any time of the day. */
    protected function busesWithoutDriver(int $operatorId, $rows)
    {
        $replacing = $rows->filter(fn ($r) => $r['substitution'])->map(fn ($r) => $r['bus']->id)->all();

        return Bus::where('operator_id', $operatorId)
            ->where(fn ($q) => $q->whereHas('trips', fn ($t) => $t->where('status', '!=', 'Cancelled'))->orWhereIn('id', $replacing))
            ->whereDoesntHave('crew', fn ($q) => $q->where('role', 'Driver'))
            ->orderBy('bus_number')->pluck('bus_number');
    }
}
