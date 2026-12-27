<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * `otp` holds an HMAC of the code (see OtpService), never the code itself.
 */
#[Fillable(['phone', 'otp', 'attempts', 'type', 'is_verified', 'verified_at', 'expires_at'])]
#[Hidden(['otp'])]
class OtpVerification extends Model
{
    use HasFactory, MassPrunable;

    /** Plain code, set only on the instance returned by OtpService::generateOtpForPinReset(). Never saved. */
    public ?string $plainOtp = null;

    /**
     * Get the attributes that should be cast.
     */
    protected function casts(): array
    {
        return [
            'is_verified' => 'boolean',
            'attempts'    => 'integer',
            'verified_at' => 'datetime',
            'expires_at'  => 'datetime',
        ];
    }

    /** Expired OTPs are removed daily by `model:prune`. */
    public function prunable(): Builder
    {
        return static::where('expires_at', '<', now()->subDay());
    }

    /**
     * Check if OTP has expired.
     */
    public function isExpired(): bool
    {
        return now()->isAfter($this->expires_at);
    }

    /**
     * Verify the OTP.
     */
    public function verify()
    {
        $this->update(['is_verified' => true, 'verified_at' => now()]);
    }
}
