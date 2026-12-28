<?php
namespace App\Http\Controllers\Api\V1\Fleet;

use App\Http\Requests\Fleet\StoreSubstitutionRequest;
use App\Http\Resources\ApiResponse;
use App\Http\Resources\Fleet\SubstitutionResource;
use App\Services\Fleet\FleetScope;
use App\Services\Fleet\SubstitutionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SubstitutionController
{
    public function __construct(protected SubstitutionService $substitutions) {}

    // Today and later.
    public function index(Request $request): JsonResponse
    {
        return ApiResponse::success(
            SubstitutionResource::collection($this->substitutions->upcoming(FleetScope::owner($request->user()->operator_id))),
            'Substitutions retrieved'
        );
    }

    public function store(StoreSubstitutionRequest $request): JsonResponse
    {
        $user = $request->user();

        return ApiResponse::success(
            new SubstitutionResource($this->substitutions->create(FleetScope::owner($user->operator_id), $user->id, $request->validated())),
            'Replacement bus scheduled',
            201
        );
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        return $this->substitutions->cancel(FleetScope::owner($request->user()->operator_id), $id)
            ? ApiResponse::success(null, 'Replacement cancelled')
            : ApiResponse::error('Substitution not found', null, 404);
    }
}
