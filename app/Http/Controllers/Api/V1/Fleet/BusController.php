<?php
namespace App\Http\Controllers\Api\V1\Fleet;

use App\Http\Requests\Fleet\AssignCrewRequest;
use App\Http\Requests\Fleet\ListBusesRequest;
use App\Http\Requests\Fleet\SaveBusRequest;
use App\Http\Resources\ApiResponse;
use App\Http\Resources\Fleet\BusServiceResource;
use App\Http\Resources\Fleet\DocumentResource;
use App\Http\Resources\Fleet\FleetBusResource;
use App\Http\Resources\TripResource;
use App\Services\Fleet\DocumentService;
use App\Services\Fleet\FleetBusService;
use App\Services\Fleet\FleetTripService;
use App\Services\Fleet\MoneyService;
use App\Services\Fleet\ServiceLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BusController
{
    public function __construct(
        protected FleetBusService $buses,
        protected FleetTripService $trips,
        protected DocumentService $documents,
        protected ServiceLogService $services,
        protected MoneyService $money
    ) {}

    public function index(ListBusesRequest $request): JsonResponse
    {
        $buses = $this->buses->list($request->user()->operator_id, $request->validated(), $request->perPage());

        return ApiResponse::paginated(FleetBusResource::collection($buses), 'Buses retrieved');
    }

    /** The bus with its trips, papers, latest services and this month's money. */
    public function show(Request $request, int $id): JsonResponse
    {
        $operatorId = $request->user()->operator_id;
        $bus        = $this->buses->find($operatorId, $id);
        if (! $bus) {
            return ApiResponse::error('Bus not found', null, 404);
        }

        return ApiResponse::success([
            'bus'       => new FleetBusResource($bus),
            'trips'     => TripResource::collection($this->trips->list($operatorId, ['bus_id' => $id], 100)),
            'documents' => DocumentResource::collection($this->documents->list($operatorId, $id)),
            'services'  => BusServiceResource::collection($this->services->list($operatorId, $id, 5)),
            'month'     => $this->money->busMonth($operatorId, $id, now()->format('Y-m')),
        ], 'Bus retrieved');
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
