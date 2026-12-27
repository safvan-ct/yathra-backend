<?php
namespace App\Http\Controllers\Api\V1\Fleet;

use App\Http\Requests\Fleet\SaveDocumentRequest;
use App\Http\Resources\ApiResponse;
use App\Http\Resources\Fleet\DocumentResource;
use App\Services\Fleet\DocumentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DocumentController
{
    public function __construct(protected DocumentService $documents) {}

    // All of them, the first to expire on top.
    public function index(Request $request): JsonResponse
    {
        return ApiResponse::success(DocumentResource::collection($this->documents->list($request->user()->operator_id)), 'Papers retrieved');
    }

    public function store(SaveDocumentRequest $request): JsonResponse
    {
        return ApiResponse::success(new DocumentResource($this->documents->create($request->user()->operator_id, $request->validated())), 'Paper added', 201);
    }

    public function update(SaveDocumentRequest $request, int $id): JsonResponse
    {
        $document = $this->documents->update($request->user()->operator_id, $id, $request->validated());

        return $document
            ? ApiResponse::success(new DocumentResource($document), 'Paper updated')
            : ApiResponse::error('Paper not found', null, 404);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        return $this->documents->delete($request->user()->operator_id, $id)
            ? ApiResponse::success(null, 'Paper removed')
            : ApiResponse::error('Paper not found', null, 404);
    }
}
