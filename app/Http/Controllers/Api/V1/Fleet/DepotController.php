<?php
namespace App\Http\Controllers\Api\V1\Fleet;

use App\Http\Requests\Fleet\DayRequest;
use App\Http\Requests\Fleet\Depot\DraftTripsRequest;
use App\Http\Requests\Fleet\Depot\SaveScheduleRequest;
use App\Http\Requests\Fleet\Depot\SetBusRequest;
use App\Http\Requests\Fleet\SaveDayStatusRequest;
use App\Http\Resources\ApiResponse;
use App\Http\Resources\Fleet\FleetBusResource;
use App\Http\Resources\Fleet\ScheduleResource;
use App\Services\Fleet\DayStatusService;
use App\Services\Fleet\DepotDayService;
use App\Services\Fleet\FleetScope;
use App\Services\Fleet\ScheduleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Depot staff (KSRTC): the day at their station and their depot's timetable. */
class DepotController
{
    public function __construct(
        protected DepotDayService $day,
        protected ScheduleService $schedules,
        protected DayStatusService $statuses
    ) {}

    public function day(DayRequest $request): JsonResponse
    {
        $depot = $request->user()->depot;
        $trips = $this->day->day($depot, $request->day());

        return ApiResponse::success(['trips' => $trips, 'schedules' => $this->day->schedules($depot, $trips, $request->day())], 'Day retrieved');
    }

    public function saveStatus(SaveDayStatusRequest $request, int $id): JsonResponse
    {
        $user = $request->user();

        return $this->statuses->save(FleetScope::depot($user->depot), $user->id, $id, $request->validated())
            ? ApiResponse::success(null, 'Trip updated for that day')
            : ApiResponse::error('Trip not found on that date', null, 404);
    }

    public function undoStatus(DayRequest $request, int $id): JsonResponse
    {
        return $this->statuses->undo(FleetScope::depot($request->user()->depot), $id, $request->day()->toDateString())
            ? ApiResponse::success(null, 'Trip runs as usual')
            : ApiResponse::error('Nothing to undo', null, 404);
    }

    public function setBus(SetBusRequest $request, int $id): JsonResponse
    {
        $user = $request->user();

        return $this->changed($this->day->setBus($user->depot, $user->id, $id, $request->validated()), 'Bus saved for');
    }

    public function removeBus(DayRequest $request, int $id): JsonResponse
    {
        return $this->changed($this->day->removeBus($request->user()->depot, $id, $request->day()->toDateString()), 'Bus removed from');
    }

    public function cancelDay(DayRequest $request, int $id): JsonResponse
    {
        $user   = $request->user();
        $reason = $request->validate(['reason' => 'nullable|string|max:255'])['reason'] ?? null;

        return $this->changed($this->day->cancelDay($user->depot, $user->id, $id, $request->day()->toDateString(), $reason), 'Cancelled');
    }

    public function undoCancelDay(DayRequest $request, int $id): JsonResponse
    {
        return $this->changed($this->day->undoCancelDay($request->user()->depot, $id, $request->day()->toDateString()), 'Back again:');
    }

    protected function changed(?int $trips, string $what): JsonResponse
    {
        return $trips
            ? ApiResponse::success(['trips' => $trips], "{$what} {$trips} " . ($trips === 1 ? 'trip' : 'trips'))
            : ApiResponse::error('Nothing to change on that day', null, 404);
    }

    public function buses(Request $request): JsonResponse
    {
        $filters = $request->validate(['search' => 'nullable|string|max:100']);

        return ApiResponse::paginated(FleetBusResource::collection($this->day->buses($request->user()->depot, $filters, $request->perPage())), 'Buses retrieved');
    }

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate(['search' => 'nullable|string|max:100', 'plan' => 'nullable|in:week,season,dates']);

        return ApiResponse::paginated(ScheduleResource::collection($this->schedules->list($request->user()->depot, $filters, $request->perPage())), 'Schedules retrieved');
    }

    public function draft(DraftTripsRequest $request): JsonResponse
    {
        $v = $request->validated();

        return ApiResponse::success($this->schedules->draft((int) $v['route_id'], $v['first'], (int) $v['length'], (int) $v['wait'], (int) $v['count']), 'Trips to check');
    }

    public function store(SaveScheduleRequest $request): JsonResponse
    {
        return ApiResponse::success(new ScheduleResource($this->schedules->create($request->user()->depot, $request->validated())), 'Schedule added', 201);
    }

    public function update(SaveScheduleRequest $request, int $id): JsonResponse
    {
        $schedule = $this->schedules->update($request->user()->depot, $id, $request->validated());

        return $schedule
            ? ApiResponse::success(new ScheduleResource($schedule), 'Schedule updated')
            : ApiResponse::error('Schedule not found', null, 404);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        return $this->schedules->delete($request->user()->depot, $id)
            ? ApiResponse::success(null, 'Schedule removed')
            : ApiResponse::error('Schedule not found', null, 404);
    }
}
