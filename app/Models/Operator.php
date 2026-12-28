<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Operator extends Model
{
    use HasFactory, SoftDeletes;

    public $dontLog = []; // is_active and is_public changes are logged

    protected $fillable = [
        'name',
        'type',
        'phone',
        'email',
        'address',
        'is_public',
        'is_active',
    ];

    protected $casts = [
        'is_public' => 'boolean',
        'is_active' => 'boolean',
    ];

    /** The bus owner's login account. */
    public function owner()
    {
        return $this->hasOne(User::class);
    }

    public function buses()
    {
        return $this->hasMany(Bus::class);
    }
}
