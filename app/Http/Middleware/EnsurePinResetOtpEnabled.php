<?php
namespace App\Http\Middleware;

use App\Http\Resources\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePinResetOtpEnabled
{
    /**
     * Block the OTP PIN reset endpoints until OTPs can be delivered by SMS.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('auth.pin_reset_otp_enabled')) {
            return ApiResponse::error('PIN reset by OTP is not available. Please contact us on WhatsApp.', null, 503);
        }

        return $next($request);
    }
}
