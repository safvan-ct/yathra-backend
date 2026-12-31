<?php
namespace App\Services;

use App\Models\City;
use App\Repositories\Interfaces\CityRepositoryInterface;
use App\Services\Concerns\ChecksImportRows;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

class CityService
{
    use ChecksImportRows;

    public function __construct(
        protected CityRepositoryInterface $cityRepository
    ) {}

    public function list(array $filters = [], int $perPage = 15)
    {
        return $this->cityRepository->paginate($filters, $perPage);
    }

    public function create(array $data)
    {
        $this->assertNameFree($data);

        return $this->cityRepository->create($data);
    }

    public function get(int $id)
    {
        return $this->cityRepository->find($id);
    }

    public function update(int $id, array $data)
    {
        if ($city = City::find($id)) {
            $this->assertNameFree($data, $city);
        }

        return $this->cityRepository->update($id, $data);
    }

    public function delete(int $id)
    {
        return $this->cityRepository->delete($id);
    }

    public function validateImport(array $rows)
    {
        return $this->checkRows($rows, [
            'name'        => 'required|string|max:255|not_regex:/[<>]/',
            'local_name'  => 'nullable|string|max:255|not_regex:/[<>]/',
            'code'        => 'nullable|string|max:5|unique:cities,code',
            'district_id' => 'required|integer|exists:districts,id',
        ], 'cities', ['district_id']);
    }

    public function bulkStore(array $data)
    {
        return $this->cityRepository->bulkCreate($data);
    }

    public function toggleStatus(int $id, string $column = 'is_active')
    {
        $city = $this->get($id);
        return $this->cityRepository->update($id, [
            $column => ! $city->$column,
        ]);
    }

    /** A city name is used once per district. */
    protected function assertNameFree(array $data, ?City $city = null): void
    {
        $key = array_merge($city?->only(['district_id', 'name']) ?? [], Arr::only($data, ['district_id', 'name']));
        if ($city && ! $city->fill($key)->isDirty()) {
            return; // name and place stay as they are
        }

        if (City::where($key)->when($city, fn ($q) => $q->whereKeyNot($city->id))->exists()) {
            throw ValidationException::withMessages(['name' => ['A city with this name is already in this district.']]);
        }
    }
}
