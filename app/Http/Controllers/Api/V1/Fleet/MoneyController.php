<?php
namespace App\Http\Controllers\Api\V1\Fleet;

use App\Http\Requests\Fleet\MonthRequest;
use App\Http\Requests\Fleet\SaveEntryRequest;
use App\Http\Resources\ApiResponse;
use App\Http\Resources\Fleet\EntryResource;
use App\Services\Fleet\MoneyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MoneyController
{
    public function __construct(protected MoneyService $money) {}

    public function show(MonthRequest $request): JsonResponse
    {
        $data = $this->money->month($request->user()->operator_id, $request->month());

        return ApiResponse::success(['entries' => EntryResource::collection($data['entries'])] + $data, 'Money retrieved');
    }

    public function store(SaveEntryRequest $request): JsonResponse
    {
        return ApiResponse::success(EntryResource::collection($this->money->create($request->user()->operator_id, $request->validated())), 'Saved', 201);
    }

    public function update(SaveEntryRequest $request, int $id): JsonResponse
    {
        $entry = $this->money->update($request->user()->operator_id, $id, $request->validated());

        return $entry
            ? ApiResponse::success(new EntryResource($entry), 'Saved')
            : ApiResponse::error('Entry not found', null, 404);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        return $this->money->delete($request->user()->operator_id, $id)
            ? ApiResponse::success(null, 'Entry removed')
            : ApiResponse::error('Entry not found', null, 404);
    }
}
