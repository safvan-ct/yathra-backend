<?php
namespace App\Services;

use App\Models\OtpVerification;

/**
 * PIN-reset OTPs.
 * - Stored as an HMAC (keyed with APP_KEY), never in plain text.
 * - Valid for 10 minutes; at most MAX_ATTEMPTS wrong guesses, then the OTP is destroyed.
 */
class OtpService
{
    public const MAX_ATTEMPTS = 5;

    public function __construct(protected SecurityEventService $events) {}

    /**
     * Generate an OTP for PIN reset. The plain code is only available on the
     * returned model's $plainOtp property (to send by SMS) and is never saved.
     */
    public function generateOtpForPinReset(string $phone): OtpVerification
    {
        // Invalidate previous OTPs
        OtpVerification::where('phone', $phone)->where('type', 'pin_reset')->delete();

        $otp = (string) random_int(100000, 999999);

        $verification = OtpVerification::create([
            'phone'      => $phone,
            'otp'        => $this->hash($otp),
            'type'       => 'pin_reset',
            'expires_at' => now()->addMinutes(10),
        ]);

        $verification->plainOtp = $otp;

        return $verification;
    }

    /**
     * Step 1: check the code and mark it verified.
     */
    public function verifyOtp(string $phone, string $otp, string $type = 'pin_reset'): bool
    {
        $verification = $this->current($phone, $type, false);

        if (! $this->matches($verification, $phone, $otp)) {
            return false;
        }

        $verification->verify();
        return true;
    }

    /**
     * Step 2 (reset-pin): the same code must have been verified and still be in time.
     */
    public function verifiedOtp(string $phone, string $otp, string $type = 'pin_reset'): bool
    {
        return $this->matches($this->current($phone, $type, true), $phone, $otp);
    }

    /**
     * Delete all OTPs of a phone, so a used OTP cannot be reused.
     */
    public function deleteOtps(string $phone, string $type = 'pin_reset'): void
    {
        OtpVerification::where('phone', $phone)->where('type', $type)->delete();
    }

    /**
     * Get unverified OTP.
     */
    public function getUnverifiedOtp(string $phone, string $type = 'pin_reset'): ?OtpVerification
    {
        return OtpVerification::where('phone', $phone)
            ->where('type', $type)
            ->where('is_verified', false)
            ->where('expires_at', '>', now())
            ->first();
    }

    protected function current(string $phone, string $type, bool $verified): ?OtpVerification
    {
        return OtpVerification::where('phone', $phone)
            ->where('type', $type)
            ->where('is_verified', $verified)
            ->latest('id')
            ->first();
    }

    /** Constant-time compare; counts wrong guesses and destroys the OTP after MAX_ATTEMPTS. */
    protected function matches(?OtpVerification $verification, string $phone, string $otp): bool
    {
        if (! $verification || $verification->isExpired()) {
            $this->events->record(SecurityEventService::OTP_FAILED, $phone, ['reason' => 'missing_or_expired']);
            return false;
        }

        if (hash_equals($verification->otp, $this->hash($otp))) {
            return true;
        }

        $verification->increment('attempts');
        $this->events->record(SecurityEventService::OTP_FAILED, $phone, ['reason' => 'wrong_code', 'attempts' => $verification->attempts]);

        if ($verification->attempts >= self::MAX_ATTEMPTS) {
            $verification->delete();
        }

        return false;
    }

    protected function hash(string $otp): string
    {
        return hash_hmac('sha256', $otp, (string) config('app.key'));
    }
}
