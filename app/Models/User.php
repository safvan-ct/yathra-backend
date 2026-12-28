<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'phone', 'pin', 'is_active', 'trust_score', 'trust_level', 'login_attempts', 'last_login_attempt'])]
#[Hidden(['pin'])]
class User extends Authenticatable
{
    use HasFactory, Notifiable, HasApiTokens;

    public $dontLog = ['is_active', 'pin', 'remember_token', 'login_attempts', 'last_login_attempt'];

    protected function casts(): array
    {
        return [
            'pin'                => 'hashed',
            'is_active'          => 'boolean',
            'last_login_attempt' => 'datetime',
        ];
    }

    /** The operator this user owns (bus owner app). Set only from the admin panel, so not fillable. */
    public function operator(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Operator::class);
    }

    /** The depot this user works at (Government operators). Set only from the admin panel, so not fillable. */
    public function depot(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Depot::class);
    }

    public function suggestions(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Suggestion::class);
    }

    public function rewards(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(UserReward::class);
    }

    public function getTotalPointsAttribute(): int
    {
        return $this->rewards()->sum('points');
    }
}
