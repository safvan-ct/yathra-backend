<?php
namespace App\Services;

use App\Models\Operator;
use App\Models\User;
use App\Repositories\Interfaces\OperatorRepositoryInterface;
use Illuminate\Validation\ValidationException;

class OperatorService
{
    /** Seeded catch-all that holds many owners' buses. It must never belong to one owner. */
    private const SHARED_OPERATOR = 'Private';

    public function __construct(
        protected OperatorRepositoryInterface $operatorRepository
    ) {}

    public function list(array $filters = [], int $perPage = 15)
    {
        return $this->operatorRepository->paginate($filters, $perPage);
    }

    public function query(array $filters = [])
    {
        return $this->operatorRepository->getQuery($filters);
    }

    public function get(int $id)
    {
        return $this->operatorRepository->find($id);
    }

    public function create(array $data)
    {
        return $this->operatorRepository->create($data);
    }

    public function update(int $id, array $data)
    {
        return $this->operatorRepository->update($id, $data);
    }

    /**
     * Link the bus owner's login (yathra-fleat) to an operator, or unlink it with an empty phone.
     * The account must already exist. A replaced owner is signed out of the owner app.
     */
    public function setOwner(Operator $operator, ?string $phone): ?User
    {
        $digits = preg_replace('/\D/', '', (string) $phone);
        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            $digits = substr($digits, 2);
        }

        $owner = null;
        if ($digits !== '') {
            $owner = User::where('phone', $digits)->where('is_active', true)->first();
            $error = match (true) {
                $operator->type === 'Government' || strcasecmp($operator->name, self::SHARED_OPERATOR) === 0
                    => 'This operator is shared, so it cannot have one owner. Create an operator for the owner and move their buses to it.',
                ! $owner => 'No active account uses this number. Ask the owner to create one in Yathra Fleet first.',
                $owner->operator_id && $owner->operator_id !== $operator->id => 'This account already owns another operator.',
                default => null,
            };
            if ($error) {
                throw ValidationException::withMessages(['owner_phone' => [$error]]);
            }
        }

        User::where('operator_id', $operator->id)->when($owner, fn ($q) => $q->whereKeyNot($owner->id))->get()
            ->each(function (User $old) {
                $old->forceFill(['operator_id' => null])->save();
                $old->tokens()->where('name', UserAuthService::FLEET_APP['name'])->delete();
            });

        $owner?->forceFill(['operator_id' => $operator->id])->save();

        return $owner;
    }

    public function delete(int $id)
    {
        return $this->operatorRepository->delete($id);
    }
}
