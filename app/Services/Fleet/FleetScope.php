<?php
namespace App\Services\Fleet;

use App\Models\Depot;
use App\Models\Operator;
use App\Models\Trip;
use Illuminate\Database\Eloquent\Builder;

/** Whose trips a request may see and change: all trips of an owner's buses, or the trips of one depot. */
class FleetScope
{
    private function __construct(public readonly int $operatorId, public readonly ?int $depotId = null) {}

    public static function owner(int $operatorId): self
    {
        return new self($operatorId);
    }

    public static function depot(Depot $depot): self
    {
        return new self($depot->operator_id, $depot->id);
    }

    public function trips(): Builder
    {
        return $this->depotId
            ? Trip::where('depot_id', $this->depotId)
            : Trip::whereHas('bus', fn ($q) => $q->where('operator_id', $this->operatorId));
    }

    /** First statement of a transaction that changes a day: one change at a time per owner or depot. */
    public function lock(): void
    {
        ($this->depotId ? Depot::whereKey($this->depotId) : Operator::whereKey($this->operatorId))->lockForUpdate()->first();
    }
}
