<?php
namespace App\Http\Controllers\Api\V1\Fleet;

use App\Http\Requests\Fleet\SaveCrewRequest;
use App\Http\Resources\ApiResponse;
use App\Http\Resources\Fleet\CrewResource;
use App\Services\Fleet\CrewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CrewController
{
    public function __construct(protected CrewService $crew) {}

    public function index(Request $request): JsonResponse
    {
        $crew = $this->crew->list($request->user()->operator_id, $request->only(['role', 'search', 'driver', 'is_active']), $request->perPage());

        return ApiResponse::paginated(CrewResource::collection($crew), 'Staff retrieved');
    }

    public function store(SaveCrewRequest $request): JsonResponse
    {
        $member = $this->crew->create($request->user()->operator_id, $request->validated());

        return ApiResponse::success(new CrewResource($member), 'Staff added', 201);
    }

    public function update(SaveCrewRequest $request, int $id): JsonResponse
    {
        $member = $this->crew->update($request->user()->operator_id, $id, $request->validated());

        return $member
            ? ApiResponse::success(new CrewResource($member), 'Staff updated')
            : ApiResponse::error('Staff member not found', null, 404);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        return $this->crew->delete($request->user()->operator_id, $id)
            ? ApiResponse::success(null, 'Staff removed')
            : ApiResponse::error('Staff member not found', null, 404);
    }
}
