<?php
namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\Depot;
use App\Services\DepotAccountService;
use App\Services\DepotBusService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Changes made from a depot's page: staff logins (admin + developer only, see routes) and its buses. */
class DepotManageController extends Controller
{
    public function createStaff(Request $request, int $id, DepotAccountService $accounts): JsonResponse
    {
        $data   = $request->validate(['staff_name' => 'required|string|max:100|not_regex:/[<>]/', 'staff_phone' => 'required|string|max:20']);
        $result = $accounts->createStaff($this->depot($id), $data['staff_name'], $data['staff_phone']);

        return $this->pinResponse('Login created. Give this PIN to them now; it is not shown again.', $result);
    }

    public function linkStaff(Request $request, int $id, DepotAccountService $accounts): JsonResponse
    {
        $data = $request->validate(['staff_phone' => 'required|string|max:20']);
        $user = $accounts->linkStaff($this->depot($id), $data['staff_phone']);

        return response()->json(['message' => ($user->name ?: 'The account') . ' can now work for this depot in Yathra Fleet.']);
    }

    public function removeStaff(int $id, int $userId, DepotAccountService $accounts): JsonResponse
    {
        $user = $accounts->removeStaff($this->depot($id), $userId);

        return response()->json(['message' => ($user->name ?: 'They') . ' no longer work for this depot and were signed out of Yathra Fleet.']);
    }

    public function resetPin(int $id, int $userId, DepotAccountService $accounts): JsonResponse
    {
        return $this->pinResponse('New PIN made. They are signed out everywhere until they use it.', $accounts->resetPin($this->depot($id), $userId));
    }

    public function addBuses(Request $request, int $id, DepotBusService $buses): JsonResponse
    {
        $data = $request->validate(['bus_ids' => 'required|array|min:1|max:300', 'bus_ids.*' => 'integer']);

        return $this->movedResponse($buses->assign($data['bus_ids'], $this->depot($id)));
    }

    public function moveBus(Request $request, int $id, int $busId, DepotBusService $buses): JsonResponse
    {
        $from = $this->depot($id);
        $data = $request->validate(['depot_id' => ['required', 'integer', Rule::notIn([$id])]]);
        $to   = Depot::with('operator')->where('operator_id', $from->operator_id)->findOrFail($data['depot_id']);
        abort_unless($from->buses()->whereKey($busId)->exists(), 404);

        return $this->movedResponse($buses->assign([$busId], $to));
    }

    public function removeBus(int $id, int $busId, DepotBusService $buses): JsonResponse
    {
        $bus = $buses->remove($this->depot($id), $busId);

        return response()->json(['message' => "{$bus->bus_name} has no home depot now. It stays with the operator."]);
    }

    protected function depot(int $id): Depot
    {
        return Depot::with('operator')->findOrFail($id);
    }

    protected function pinResponse(string $message, array $result): JsonResponse
    {
        return response()->json([
            'message' => $message,
            'pin'     => $result['pin'],
            'phone'   => $result['user']->phone,
            'name'    => $result['user']->name,
        ])->header('Cache-Control', 'no-store');
    }

    protected function movedResponse(array $result): JsonResponse
    {
        $moved   = count($result['moved']);
        $message = $moved ? "Added {$moved} " . ($moved === 1 ? 'bus' : 'buses') . '.' : 'No bus was added.';
        if ($result['skipped']) {
            $message .= ' Not added: ' . implode('; ', $result['skipped']) . '.';
        }

        return response()->json(['message' => $message] + $result, $moved || ! $result['skipped'] ? 200 : 422);
    }
}
