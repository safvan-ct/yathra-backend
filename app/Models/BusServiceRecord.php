<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Work done on a bus. Its cost is also a FleetEntry, kept in step by ServiceLogService. */
class BusServiceRecord extends Model
{
    use SoftDeletes;

    protected $table = 'bus_services';

    public const WARN_DAYS = 7;

    protected $fillable = [
        'operator_id',
        'bus_id',
        'date',
        'work',
        'cost',
        'note',
        'next_due_on',
    ];

    protected $casts = [
        'date'        => 'date:Y-m-d',
        'next_due_on' => 'date:Y-m-d',
        'cost'        => 'float',
    ];

    public function bus()
    {
        return $this->belongsTo(Bus::class)->withTrashed(); // history stays after the bus is removed
    }

    public function entry()
    {
        return $this->hasOne(FleetEntry::class, 'bus_service_id');
    }
}
