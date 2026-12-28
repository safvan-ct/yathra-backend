<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A depot of a Government operator. Its staff see the trips passing its station and manage the depot's own trips. */
class Depot extends Model
{
    use SoftDeletes;

    protected $fillable = ['operator_id', 'station_id', 'name', 'code', 'phone', 'is_active'];

    protected $attributes = ['is_active' => true];

    protected $casts = ['is_active' => 'boolean'];

    public function operator()
    {
        return $this->belongsTo(Operator::class);
    }

    public function station()
    {
        return $this->belongsTo(Station::class);
    }

    /** People who sign in to Yathra Fleet for this depot. */
    public function staff()
    {
        return $this->hasMany(User::class);
    }

    /** Buses whose home depot this is (buses.depot_id). */
    public function buses()
    {
        return $this->hasMany(Bus::class);
    }

    public function schedules()
    {
        return $this->hasMany(DepotSchedule::class);
    }

    public function trips()
    {
        return $this->hasMany(Trip::class);
    }
}
