<?php
namespace App\Http\Controllers\Api\V1\Fleet;

use App\Http\Requests\Fleet\SaveTripRequest;
use App\Http\Resources\ApiResponse;
use App\Http\Resources\TripResource;
use App\Services\Fleet\FleetTripService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TripController
{
    public function __construct(protected FleetTripService $trips) {}

    public function index(Request $request): JsonResponse
    {
        $trips = $this->trips->list($request->user()->operator_id, ['bus_id' => $request->integer('bus_id')], $request->perPage());

        return ApiResponse::paginated(TripResource::collection($trips), 'Trips retrieved');
    }

    public function store(SaveTripRequest $request): JsonResponse
    {
        $trip = $this->trips->create($request->user()->operator_id, $request->validated());

        return ApiResponse::success(new TripResource($trip), 'Trip added', 201);
    }

    public function update(SaveTripRequest $request, int $id): JsonResponse
    {
        $trip = $this->trips->update($request->user()->operator_id, $id, $request->validated());

        return $trip
            ? ApiResponse::success(new TripResource($trip), 'Trip updated')
            : ApiResponse::error('Trip not found', null, 404);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        return $this->trips->delete($request->user()->operator_id, $id)
            ? ApiResponse::success(null, 'Trip removed')
            : ApiResponse::error('Trip not found', null, 404);
    }
}
