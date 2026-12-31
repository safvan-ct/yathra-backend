<?php
namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\StoreTripRequest;
use App\Http\Requests\UpdateTripRequest;
use App\Http\Resources\ApiResponse;
use App\Http\Resources\StationResource;
use App\Models\Station;
use App\Models\Trip;
use App\Http\Resources\TripResource;
use App\Services\TripDayService;
use App\Services\TripService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TripController
{
    public function __construct(
        protected TripService $tripService,
        protected TripDayService $tripDay
    ) {}

    public function index(Request $request): JsonResponse
    {
        $trips = $this->tripService->list($request->only(['route_id', 'bus_id', 'operator_id', 'status']) + ['for_passengers' => true], $request->perPage());
        $this->tripDay->apply($trips);

        return ApiResponse::paginated(TripResource::collection($trips), 'Trips retrieved', 200);
    }

    public function store(StoreTripRequest $request): JsonResponse
    {
        $trip = $this->tripService->create($request->validated());
        return ApiResponse::success(new TripResource($trip), 'Trip created', 201);
    }

    public function show(int $id): JsonResponse
    {
        $trip = Trip::forPassengers()->whereKey($id)->exists() ? $this->tripService->get($id) : null;
        if (! $trip) {
            return ApiResponse::error('Trip not found', null, 404);
        }

        $this->tripDay->apply([$trip]);

        return ApiResponse::success(new TripResource($trip), 'Trip retrieved', 200);
    }

    public function update(UpdateTripRequest $request, int $id): JsonResponse
    {
        $trip = $this->tripService->update($id, $request->validated());
        if (! $trip) {
            return ApiResponse::error('Trip not found', null, 404);
        }

        return ApiResponse::success(new TripResource($trip), 'Trip updated', 200);
    }

    public function destroy(int $id): JsonResponse
    {
        $deleted = $this->tripService->delete($id);
        if (! $deleted) {
            return ApiResponse::error('Trip not found', null, 404);
        }

        return ApiResponse::success(null, 'Trip deleted', 200);
    }

    public function active(Request $request): JsonResponse
    {
        $trips = $this->tripService->listActive($request->only(['route_id', 'bus_id', 'operator_id', 'status']), $request->perPage());
        return ApiResponse::paginated(TripResource::collection($trips), 'Active trips retrieved', 200);
    }

    public function byDay(Request $request, int $dayIndex): JsonResponse
    {
        $trips = $this->tripService->getByDayIndex($dayIndex, $request->only(['route_id', 'bus_id', 'operator_id', 'status']), $request->perPage());
        return ApiResponse::paginated(TripResource::collection($trips), 'Trips retrieved', 200);
    }

    public function today(Request $request): JsonResponse
    {
        $trips = $this->tripService->listTodayRunning($request->only(['route_id', 'bus_id', 'operator_id', 'status']), $request->perPage());
        return ApiResponse::paginated(TripResource::collection($trips), "Today's running trips retrieved", 200);
    }

    // GET /stations/{id}/trips: the stop plus every active trip passing it, by time at the stop.
    public function atStation(int $id): JsonResponse
    {
        $station = Station::with('localBody')->where('is_active', true)->find($id);
        if (! $station) {
            return ApiResponse::error('Stop not found', null, 404);
        }

        return ApiResponse::success([
            'station' => new StationResource($station),
            'trips'   => $this->tripService->getTripsAtStation($id),
        ], 'Trips retrieved', 200);
    }

    public function buses(Request $request): JsonResponse
    {
        $trips = $this->tripService->getBusesBetweenStations((int) $request->input('from'), (int) $request->input('to'));
        return ApiResponse::success($trips, "Trips retrieved", 200);
    }
}
