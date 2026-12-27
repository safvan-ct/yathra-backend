<?php
namespace App\Http\Controllers\Api\V1\Fleet;

use App\Http\Requests\Fleet\SaveServiceRequest;
use App\Http\Resources\ApiResponse;
use App\Http\Resources\Fleet\BusServiceResource;
use App\Services\Fleet\ServiceLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ServiceController
{
    public function __construct(protected ServiceLogService $services) {}

    public function index(Request $request): JsonResponse
    {
        $services = $this->services->list($request->user()->operator_id, $request->integer('bus_id') ?: null, $request->perPage());

        return ApiResponse::paginated(BusServiceResource::collection($services), 'Services retrieved');
    }

    public function store(SaveServiceRequest $request): JsonResponse
    {
        return ApiResponse::success(new BusServiceResource($this->services->create($request->user()->operator_id, $request->validated())), 'Service added', 201);
    }

    public function update(SaveServiceRequest $request, int $id): JsonResponse
    {
        $service = $this->services->update($request->user()->operator_id, $id, $request->validated());

        return $service
            ? ApiResponse::success(new BusServiceResource($service), 'Service updated')
            : ApiResponse::error('Service not found', null, 404);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        return $this->services->delete($request->user()->operator_id, $id)
            ? ApiResponse::success(null, 'Service removed')
            : ApiResponse::error('Service not found', null, 404);
    }
}
