<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Another bus runs this trip on one date. The trip itself is unchanged. */
class TripSubstitution extends Model
{
    public const REASONS = ['Mechanical Breakdown', 'Driver Unavailability', 'Traffic/Delay Compensation', 'Maintenance'];

    protected $fillable = [
        'trip_id',
        'substitute_bus_id',
        'date',
        'reason',
        'created_by',
    ];

    protected $casts = [
        'date' => 'date:Y-m-d',
    ];

    public function trip()
    {
        return $this->belongsTo(Trip::class);
    }

    public function substituteBus()
    {
        return $this->belongsTo(Bus::class, 'substitute_bus_id');
    }
}
