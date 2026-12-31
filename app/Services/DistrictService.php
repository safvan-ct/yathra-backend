<?php
namespace App\Services;

use App\Repositories\Interfaces\DistrictRepositoryInterface;
use App\Services\Concerns\ChecksImportRows;

class DistrictService
{
    use ChecksImportRows;

    public function __construct(
        protected DistrictRepositoryInterface $districtRepository
    ) {}

    public function list(array $filters = [], int $perPage = 15)
    {
        return $this->districtRepository->paginate($filters, $perPage);
    }

    public function create(array $data)
    {
        $district = $this->districtRepository->create($data);
        return $district;
    }

    public function get(int $id)
    {
        return $this->districtRepository->find($id);
    }

    public function update(int $id, array $data)
    {
        $district = $this->districtRepository->update($id, $data);
        return $district;
    }

    public function delete(int $id)
    {
        return $this->districtRepository->delete($id);
    }

    public function validateImport(array $rows)
    {
        return $this->checkRows($rows, [
            'name'       => 'required|string|max:255|not_regex:/[<>]/',
            'local_name' => 'nullable|string|max:255|not_regex:/[<>]/',
            'code'       => 'required|string|max:5|unique:districts,code',
            'state_id'   => 'required|integer|exists:states,id',
        ], 'districts', ['state_id']);
    }

    public function bulkStore(array $data)
    {
        return $this->districtRepository->bulkCreate($data);
    }

    public function toggleStatus(int $id, string $column = 'is_active')
    {
        $district = $this->get($id);
        return $this->districtRepository->update($id, [
            $column => ! $district->$column,
        ]);
    }
}
