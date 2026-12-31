<?php
namespace App\Services;

use App\Repositories\Interfaces\StateRepositoryInterface;
use App\Services\Concerns\ChecksImportRows;

class StateService
{
    use ChecksImportRows;

    public function __construct(
        protected StateRepositoryInterface $stateRepository
    ) {}

    public function list(array $filters = [], int $perPage = 15)
    {
        return $this->stateRepository->paginate($filters, $perPage);
    }

    public function create(array $data)
    {
        $state = $this->stateRepository->create($data);
        return $state;
    }

    public function get(int $id)
    {
        return $this->stateRepository->find($id);
    }

    public function update(int $id, array $data)
    {
        $state = $this->stateRepository->update($id, $data);
        return $state;
    }

    public function delete(int $id)
    {
        $deleted = $this->stateRepository->delete($id);
        return $deleted;
    }

    public function validateImport(array $rows)
    {
        $results = $this->checkRows($rows, [
            'name'       => 'required|string|max:255|not_regex:/[<>]/|unique:states,name',
            'local_name' => 'nullable|string|max:255|not_regex:/[<>]/',
            'code'       => 'required|string|max:5|unique:states,code',
        ], 'states');

        foreach ($results['valid'] as &$row) {
            $row['code'] = strtoupper($row['code']);
        }

        return $results;
    }

    public function bulkStore(array $data)
    {
        return $this->stateRepository->bulkCreate($data);
    }

    public function toggleStatus(int $id, string $column = 'is_active')
    {
        $state = $this->get($id);
        return $this->stateRepository->update($id, [
            $column => ! $state->$column,
        ]);
    }
}
