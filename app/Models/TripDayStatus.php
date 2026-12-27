<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A trip is cancelled or late on one date. The trip itself is unchanged. */
class TripDayStatus extends Model
{
    public const CANCELLED = 'Cancelled';
    public const LATE      = 'Late';

    protected $fillable = [
        'trip_id',
        'date',
        'status',
        'delay_minutes',
        'reason',
        'created_by',
    ];

    protected $casts = [
        'date'          => 'date:Y-m-d',
        'delay_minutes' => 'integer',
    ];

    public function trip()
    {
        return $this->belongsTo(Trip::class);
    }
}
