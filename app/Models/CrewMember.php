<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Driver, conductor or cleaner of an operator. On one bus at a time (bus_id). */
class CrewMember extends Model
{
    use SoftDeletes;

    public const ROLES = ['Driver', 'Conductor', 'Cleaner'];

    protected $fillable = [
        'operator_id',
        'bus_id',
        'name',
        'phone',
        'role',
        'is_active',
    ];

    protected $attributes = ['is_active' => true];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function operator()
    {
        return $this->belongsTo(Operator::class);
    }

    public function bus()
    {
        return $this->belongsTo(Bus::class);
    }

    public function isDriver(): bool
    {
        return $this->role === 'Driver';
    }
}
