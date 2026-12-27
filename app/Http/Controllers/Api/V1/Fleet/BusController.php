<?php
namespace App\Http\Controllers\Api\V1\Fleet;

use App\Http\Requests\Fleet\AssignCrewRequest;
use App\Http\Requests\Fleet\SaveBusRequest;
use App\Http\Resources\ApiResponse;
use App\Http\Resources\Fleet\FleetBusResource;
use App\Services\Fleet\FleetBusService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BusController
{
    public function __construct(protected FleetBusService $buses) {}

    public function index(Request $request): JsonResponse
    {
        $buses = $this->buses->list($request->user()->operator_id, $request->only(['search']), $request->perPage());

        return ApiResponse::paginated(FleetBusResource::collection($buses), 'Buses retrieved');
    }

    public function store(SaveBusRequest $request): JsonResponse
    {
        $bus = $this->buses->create($request->user()->operator_id, $request->validated());

        return ApiResponse::success(new FleetBusResource($bus), 'Bus added', 201);
    }

    public function update(SaveBusRequest $request, int $id): JsonResponse
    {
        $bus = $this->buses->update($request->user()->operator_id, $id, $request->validated());

        return $bus
            ? ApiResponse::success(new FleetBusResource($bus), 'Bus updated')
            : ApiResponse::error('Bus not found', null, 404);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        return $this->buses->delete($request->user()->operator_id, $id)
            ? ApiResponse::success(null, 'Bus removed')
            : ApiResponse::error('Bus not found', null, 404);
    }

    public function assignCrew(AssignCrewRequest $request, int $id): JsonResponse
    {
        $data = $request->validated();
        $bus  = $this->buses->assignCrew($request->user()->operator_id, $id, $data['driver_id'], $data['staff_id']);

        return $bus
            ? ApiResponse::success(new FleetBusResource($bus), 'Crew saved')
            : ApiResponse::error('Bus not found', null, 404);
    }
}
