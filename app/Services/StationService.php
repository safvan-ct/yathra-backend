<?php
namespace App\Services;

use App\Models\Station;
use App\Repositories\Interfaces\StationRepositoryInterface;
use App\Services\Concerns\ChecksImportRows;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

class StationService
{
    use ChecksImportRows;

    public function __construct(
        protected StationRepositoryInterface $stationRepository
    ) {}

    public function list(array $filters = [], int $perPage = 15, bool $withInfo = false)
    {
        return $this->stationRepository->paginate($filters, $perPage, $withInfo);
    }

    public function create(array $data)
    {
        $this->assertNameFree($data);

        return $this->stationRepository->create($data);
    }

    public function get(int $id)
    {
        return $this->stationRepository->find($id);
    }

    public function update(int $id, array $data)
    {
        if ($station = Station::find($id)) {
            $this->assertNameFree($data, $station);
        }

        return $this->stationRepository->update($id, $data);
    }

    public function delete(int $id)
    {
        return $this->stationRepository->delete($id);
    }

    public function validateImport(array $rows)
    {
        return $this->checkRows($rows, [
            'name'       => 'required|string|max:255|not_regex:/[<>]/',
            'local_name' => 'nullable|string|max:255|not_regex:/[<>]/',
            'city_id'    => 'required|integer|exists:cities,id',
            'latitude'   => 'nullable|numeric|between:-90,90',
            'longitude'  => 'nullable|numeric|between:-180,180',
        ], 'stations', ['city_id', 'parent_id']); // imported stations have no parent
    }

    public function bulkStore(array $data)
    {
        // The CSV says latitude / longitude; the columns are lat / long.
        return $this->stationRepository->bulkCreate(array_map(function (array $row) {
            $row['lat']  = $row['latitude'];
            $row['long'] = $row['longitude'];
            unset($row['latitude'], $row['longitude']);

            return $row;
        }, $data));
    }

    public function toggleStatus(int $id, string $column = 'is_active')
    {
        $station = $this->get($id);
        return $this->stationRepository->update($id, [
            $column => ! $station->$column,
        ]);
    }

    /** Same key as the unique index (city_id, parent_id, name), which MySQL skips when parent_id is empty. */
    protected function assertNameFree(array $data, ?Station $station = null): void
    {
        $key = array_merge(['parent_id' => null], $station?->only(['city_id', 'parent_id', 'name']) ?? [], Arr::only($data, ['city_id', 'parent_id', 'name']));
        if ($station && ! $station->fill($key)->isDirty()) {
            return; // name and place stay as they are
        }

        // The index also counts removed stops, so a stop under a parent cannot take a removed one's name.
        $taken = Station::where($key)->when($key['parent_id'], fn ($q) => $q->withTrashed())
            ->when($station, fn ($q) => $q->whereKeyNot($station->id))->exists();
        if ($taken) {
            throw ValidationException::withMessages(['name' => ['A stop with this name is already in this city, under the same parent stop.']]);
        }
    }
}
