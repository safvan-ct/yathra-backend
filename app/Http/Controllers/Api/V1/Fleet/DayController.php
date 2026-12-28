<?php
namespace App\Http\Controllers\Api\V1\Fleet;

use App\Http\Requests\Fleet\DayRequest;
use App\Http\Requests\Fleet\SaveDayStatusRequest;
use App\Http\Resources\ApiResponse;
use App\Services\Fleet\DashboardService;
use App\Services\Fleet\DayStatusService;
use App\Services\Fleet\FleetDayService;
use App\Services\Fleet\FleetScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DayController
{
    public function __construct(
        protected FleetDayService $day,
        protected DashboardService $dashboard,
        protected DayStatusService $statuses
    ) {}

    public function dashboard(Request $request): JsonResponse
    {
        return ApiResponse::success($this->dashboard->get($request->user()->operator_id), 'Dashboard retrieved');
    }

    public function show(DayRequest $request): JsonResponse
    {
        return ApiResponse::success($this->day->day(FleetScope::owner($request->user()->operator_id), $request->day()), 'Trips retrieved');
    }

    public function saveStatus(SaveDayStatusRequest $request, int $id): JsonResponse
    {
        $user = $request->user();

        return $this->statuses->save(FleetScope::owner($user->operator_id), $user->id, $id, $request->validated())
            ? ApiResponse::success(null, 'Trip updated for that day')
            : ApiResponse::error('Trip not found on that date', null, 404);
    }

    public function undoStatus(DayRequest $request, int $id): JsonResponse
    {
        return $this->statuses->undo(FleetScope::owner($request->user()->operator_id), $id, $request->day()->toDateString())
            ? ApiResponse::success(null, 'Trip runs as usual')
            : ApiResponse::error('Nothing to undo', null, 404);
    }
}
