<?php
namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\CrewMember;
use App\Models\FleetDocument;
use App\Models\Operator;
use App\Services\Fleet\CrewService;
use App\Services\Fleet\DocumentService;
use App\Services\Fleet\FleetBusService;
use App\Services\OperatorAccountService;
use App\Services\OperatorBusService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Changes made from an operator's page: owner login (admin + developer only, see routes),
 * moving buses, crew and papers. Crew and papers go through the same Fleet services as the
 * owner app, so the same rules apply (scoped to this operator; another operator's id = 404).
 */
class OperatorManageController extends Controller
{
    // ---------------------------------------------------------------- owner login

    public function createOwner(Request $request, int $id, OperatorAccountService $accounts): JsonResponse
    {
        $data   = $request->validate(['owner_name' => 'required|string|max:100|not_regex:/[<>]/', 'owner_phone' => 'required|string|max:20']);
        $result = $accounts->createOwner(Operator::findOrFail($id), $data['owner_name'], $data['owner_phone']);

        return $this->pinResponse('Login created. Give the owner this PIN now; it is not shown again.', $result);
    }

    public function linkOwner(Request $request, int $id, OperatorAccountService $accounts): JsonResponse
    {
        $data = $request->validate(['owner_phone' => 'required|string|max:20']);
        $user = $accounts->linkOwner(Operator::findOrFail($id), $data['owner_phone']);

        return response()->json(['message' => ($user->name ?: 'The account') . ' can now manage this operator in Yathra Fleet.']);
    }

    public function resetPin(int $id, OperatorAccountService $accounts): JsonResponse
    {
        return $this->pinResponse('New PIN made. The owner is signed out everywhere until they use it.', $accounts->resetPin(Operator::findOrFail($id)));
    }

    public function unlinkOwner(int $id, OperatorAccountService $accounts): JsonResponse
    {
        $accounts->unlink(Operator::findOrFail($id));

        return response()->json(['message' => 'Owner login unlinked and signed out of Yathra Fleet. The account itself still exists.']);
    }

    /** The only place a PIN is sent: once, not cached, never logged. */
    protected function pinResponse(string $message, array $result): JsonResponse
    {
        return response()->json([
            'message' => $message,
            'pin'     => $result['pin'],
            'phone'   => $result['user']->phone,
            'name'    => $result['user']->name,
        ])->header('Cache-Control', 'no-store');
    }

    // ---------------------------------------------------------------- buses

    public function addBuses(Request $request, int $id, OperatorBusService $buses): JsonResponse
    {
        $data = $request->validate(['bus_ids' => 'required|array|min:1|max:200', 'bus_ids.*' => 'integer']);

        return $this->movedResponse($buses->move($data['bus_ids'], Operator::findOrFail($id)));
    }

    public function moveBus(Request $request, int $id, int $busId, OperatorBusService $buses): JsonResponse
    {
        $data = $request->validate(['operator_id' => ['required', 'integer', Rule::notIn([$id])]]);
        Operator::findOrFail($id)->buses()->whereKey($busId)->firstOrFail();

        return $this->movedResponse($buses->move([$busId], Operator::findOrFail($data['operator_id'])));
    }

    public function assignCrew(Request $request, int $id, int $busId, FleetBusService $fleet): JsonResponse
    {
        $data = $request->validate(['driver_id' => 'nullable|integer', 'staff_id' => 'nullable|integer']);
        $bus  = $fleet->assignCrew($id, $busId, $data['driver_id'] ?? null, $data['staff_id'] ?? null);
        abort_unless($bus, 404);

        return response()->json(['message' => 'Crew saved for ' . $bus->bus_name . '.']);
    }

    protected function movedResponse(array $result): JsonResponse
    {
        $moved   = count($result['moved']);
        $message = $moved ? "Moved {$moved} " . ($moved === 1 ? 'bus' : 'buses') . ' with their trips.' : 'No bus was moved.';
        if ($result['skipped']) {
            $message .= ' Not moved: ' . implode('; ', $result['skipped']) . '.';
        }

        return response()->json(['message' => $message] + $result, $moved || ! $result['skipped'] ? 200 : 422);
    }

    // ---------------------------------------------------------------- crew (same rules as Fleet SaveCrewRequest)

    public function storeCrew(Request $request, int $id, CrewService $crew): JsonResponse
    {
        Operator::findOrFail($id);
        $member = $crew->create($id, $request->validate($this->crewRules(true)) + ['is_active' => true]);

        return response()->json(['message' => "{$member->name} added."]);
    }

    public function updateCrew(Request $request, int $id, int $crewId, CrewService $crew): JsonResponse
    {
        $member = $crew->update($id, $crewId, $request->validate($this->crewRules(false)));
        abort_unless($member, 404);

        return response()->json(['message' => "{$member->name} saved."]);
    }

    public function destroyCrew(int $id, int $crewId, CrewService $crew): JsonResponse
    {
        abort_unless($crew->delete($id, $crewId), 404);

        return response()->json(['message' => 'Removed from the crew.']);
    }

    protected function crewRules(bool $create): array
    {
        $required = $create ? 'required' : 'sometimes';

        return [
            'name'      => [$required, 'string', 'max:100', 'not_regex:/[<>]/'],
            'phone'     => ['nullable', 'string', 'regex:/^[0-9]{10}$/'],
            'role'      => [$required, Rule::in(CrewMember::ROLES)],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    // ---------------------------------------------------------------- papers (same rules as Fleet SaveDocumentRequest)

    public function storeDocument(Request $request, int $id, DocumentService $documents): JsonResponse
    {
        Operator::findOrFail($id);
        $data = $request->validate([
            'bus_id'         => 'nullable|required_without:crew_member_id|prohibits:crew_member_id|integer',
            'crew_member_id' => 'nullable|integer',
            'type'           => ['required', Rule::in($request->filled('bus_id') ? FleetDocument::BUS_TYPES : FleetDocument::CREW_TYPES)],
        ] + $this->documentRules());
        $paper = $documents->create($id, array_filter($data, fn ($v) => $v !== null && $v !== ''));

        return response()->json(['message' => "{$paper->type} added."]);
    }

    public function updateDocument(Request $request, int $id, int $docId, DocumentService $documents): JsonResponse
    {
        $paper = $documents->update($id, $docId, $request->validate($this->documentRules()));
        abort_unless($paper, 404);

        return response()->json(['message' => "{$paper->type} saved."]);
    }

    public function destroyDocument(int $id, int $docId, DocumentService $documents): JsonResponse
    {
        abort_unless($documents->delete($id, $docId), 404);

        return response()->json(['message' => 'Paper removed.']);
    }

    protected function documentRules(): array
    {
        return [
            'number'     => ['nullable', 'string', 'max:60', 'not_regex:/[<>]/'],
            'expires_on' => 'required|date_format:Y-m-d|after:2000-01-01|before:2100-01-01',
        ];
    }
}
