<?php
namespace App\Services;

use App\Models\Depot;
use App\Models\Operator;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Depots of Government operators and the people who sign in for them (admin panel). */
class DepotService
{
    public function __construct(protected OperatorService $operators) {}

    public function get(int $id): ?Depot
    {
        return Depot::with(['operator', 'station', 'staff'])->find($id);
    }

    public function create(array $data): Depot
    {
        $this->check($data);

        return Depot::create($data);
    }

    public function update(int $id, array $data): ?Depot
    {
        $depot = $this->get($id);
        if (! $depot) {
            return null;
        }
        $this->check($data + $depot->only(['operator_id', 'station_id', 'name']), $depot);
        $depot->update($data);

        return $depot->fresh(['operator', 'station', 'staff']);
    }

    /** Refused while people or trips belong to it: its trips would vanish from search. */
    public function delete(int $id): bool
    {
        $depot = $this->get($id);
        if (! $depot) {
            return false;
        }
        if ($depot->staff->isNotEmpty() || $depot->trips()->exists()) {
            $this->fail('id', 'This depot still has staff or trips. Remove them first, or switch the depot off.');
        }

        return (bool) $depot->delete();
    }

    /**
     * The depot's logins become exactly these phone numbers. Every account must already exist.
     * Whoever is left out is signed out of Yathra Fleet.
     */
    public function setStaff(Depot $depot, array $phones): void
    {
        DB::transaction(function () use ($depot, $phones) {
            $keep = [];
            foreach (array_unique(array_filter(array_map([$this->operators, 'cleanPhone'], $phones))) as $phone) {
                $user  = User::where('phone', $phone)->where('is_active', true)->first();
                $error = match (true) {
                    ! $user => "No active account uses {$phone}. Ask the person to create one in Yathra Fleet first.",
                    (bool) $user->operator_id => "{$phone} is a bus owner's login.",
                    $user->depot_id && $user->depot_id !== $depot->id => "{$phone} already works at another depot.",
                    default => null,
                };
                if ($error) {
                    $this->fail('staff_phones', $error);
                }
                $keep[] = $user;
            }

            $ids = array_map(fn ($u) => $u->id, $keep);
            User::where('depot_id', $depot->id)->whereNotIn('id', $ids)->get()->each(function (User $old) {
                $old->forceFill(['depot_id' => null])->save();
                $old->tokens()->where('name', UserAuthService::FLEET_APP['name'])->delete();
            });
            foreach ($keep as $user) {
                $user->forceFill(['depot_id' => $depot->id])->save();
            }
        });
    }

    protected function check(array $data, ?Depot $depot = null): void
    {
        if (Operator::find($data['operator_id'])?->type !== 'Government') {
            $this->fail('operator_id', 'Pick a Government operator.');
        }
        if ($depot && $depot->operator_id !== (int) $data['operator_id'] && $depot->trips()->exists()) {
            $this->fail('operator_id', 'This depot has trips, so its operator cannot change.');
        }
        $taken = Depot::where('operator_id', $data['operator_id'])->whereRaw('LOWER(name) = ?', [mb_strtolower(trim($data['name']))])
            ->when($depot, fn ($q) => $q->whereKeyNot($depot->id))->exists();
        if ($taken) {
            $this->fail('name', 'This operator already has a depot with this name.');
        }
    }

    protected function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => [$message]]);
    }
}
