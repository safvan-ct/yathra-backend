<?php
namespace App\Services;

use App\Repositories\Interfaces\CityRepositoryInterface;
use App\Services\Concerns\ChecksImportRows;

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
        return $this->cityRepository->create($data);
    }

    public function get(int $id)
    {
        return $this->cityRepository->find($id);
    }

    public function update(int $id, array $data)
    {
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
        ], 'cities', 'district_id');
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
}
