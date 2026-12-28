<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One date that differs from the trip's weekly plan: runs = an extra day, not runs = a day off. */
class TripDate extends Model
{
    protected $fillable = ['trip_id', 'date', 'runs'];

    protected $casts = ['date' => 'date:Y-m-d', 'runs' => 'boolean'];
}
