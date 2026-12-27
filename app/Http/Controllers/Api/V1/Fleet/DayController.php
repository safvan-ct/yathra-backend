<?php
namespace App\Http\Controllers\Api\V1\Fleet;

use App\Http\Resources\ApiResponse;
use App\Services\Fleet\FleetDayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DayController
{
    public function __construct(protected FleetDayService $day) {}

    public function dashboard(Request $request): JsonResponse
    {
        return ApiResponse::success($this->day->dashboard($request->user()->operator_id), 'Dashboard retrieved');
    }

    public function today(Request $request): JsonResponse
    {
        return ApiResponse::success($this->day->today($request->user()->operator_id), "Today's trips retrieved");
    }
}
