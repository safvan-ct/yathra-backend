<?php
namespace App\Services\Fleet;

use App\Models\Bus;
use App\Models\CrewMember;
use App\Models\FleetDocument;
use App\Repositories\Interfaces\FleetDocumentRepositoryInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Papers of an owner's buses and drivers. */
class DocumentService
{
    public function __construct(protected FleetDocumentRepositoryInterface $documents, protected FleetDayService $day) {}

    public function list(int $operatorId, ?int $busId = null)
    {
        return $this->documents->all($operatorId, $busId);
    }

    public function create(int $operatorId, array $data): FleetDocument
    {
        return DB::transaction(function () use ($operatorId, $data) {
            $this->day->lock($operatorId); // two taps on Save must not add the paper twice

            $forBus = isset($data['bus_id']);
            $column = $forBus ? 'bus_id' : 'crew_member_id';
            $owned  = $forBus
                ? Bus::where('operator_id', $operatorId)->whereKey($data[$column])->exists()
                : CrewMember::where('operator_id', $operatorId)->where('role', 'Driver')->whereKey($data[$column])->exists();
            if (! $owned) {
                throw ValidationException::withMessages([$column => [$forBus ? 'Pick one of your buses.' : 'Pick one of your drivers.']]);
            }
            if ($this->documents->existsFor($column, (int) $data[$column], $data['type'])) {
                throw ValidationException::withMessages(['type' => ["{$data['type']} is already added. Change its date instead."]]);
            }

            return $this->documents->create(['operator_id' => $operatorId] + $data);
        });
    }

    public function update(int $operatorId, int $id, array $data): ?FleetDocument
    {
        $document = $this->documents->find($operatorId, $id);
        $document?->update($data);

        return $document;
    }

    public function delete(int $operatorId, int $id): bool
    {
        return (bool) $this->documents->find($operatorId, $id)?->delete();
    }
}
