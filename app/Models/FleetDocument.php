<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A paper of a bus, or a driver's licence, with its last valid day. One per type; renewing changes the date. */
class FleetDocument extends Model
{
    use SoftDeletes;

    public const BUS_TYPES  = ['Insurance', 'Permit', 'Fitness', 'Pollution', 'Tax'];
    public const CREW_TYPES = ['Licence'];
    public const WARN_DAYS  = 30;

    protected $fillable = [
        'operator_id',
        'bus_id',
        'crew_member_id',
        'type',
        'number',
        'expires_on',
    ];

    protected $casts = [
        'expires_on' => 'date:Y-m-d',
    ];

    public function bus()
    {
        return $this->belongsTo(Bus::class);
    }

    public function crewMember()
    {
        return $this->belongsTo(CrewMember::class);
    }

    /** 0 = today is the last valid day; negative = expired. */
    public function daysLeft(): int
    {
        return (int) today()->diffInDays($this->expires_on, false);
    }

    /** expired | ending | valid */
    public function state(): string
    {
        $days = $this->daysLeft();

        return $days < 0 ? 'expired' : ($days <= self::WARN_DAYS ? 'ending' : 'valid');
    }
}
