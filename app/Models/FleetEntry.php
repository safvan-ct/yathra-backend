<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Money in or out on one date, for one bus or (bus_id empty) the whole business. */
class FleetEntry extends Model
{
    use SoftDeletes;

    public const SERVICE = 'Service';

    /** What an owner can add. The category decides the type. */
    public const CATEGORIES = [
        'Collection' => 'income',
        'Diesel'     => 'expense',
        'Wages'      => 'expense',
        'Other'      => 'expense',
    ];

    protected $fillable = [
        'operator_id',
        'bus_id',
        'bus_service_id',
        'date',
        'type',
        'category',
        'amount',
        'note',
    ];

    protected $casts = [
        'date'   => 'date:Y-m-d',
        'amount' => 'float',
    ];

    public function bus()
    {
        return $this->belongsTo(Bus::class)->withTrashed(); // history stays after the bus is removed
    }
}
