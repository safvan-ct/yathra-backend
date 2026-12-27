<?php
namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\UserLoginRequest;
use App\Http\Requests\UserRegisterRequest;
use App\Http\Requests\UserResetPinRequest;
use App\Http\Requests\UserVerifyOtpRequest;
use App\Http\Resources\ApiResponse;
use App\Http\Resources\UserResource;
use App\Services\OtpService;
use App\Services\UserAuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserAuthController extends Controller
{
    public function __construct(
        protected UserAuthService $userAuthService,
        protected OtpService $otpService
    ) {}

    /**
     * Register a new user.
     */
    public function register(UserRegisterRequest $request): JsonResponse
    {
        $user = $this->userAuthService->register($request->input('phone'), $request->input('pin'), $request->input('name'));

        return ApiResponse::success(new UserResource($user), 'User registered successfully', 201);
    }

    /**
     * Login a user.
     */
    public function login(UserLoginRequest $request): JsonResponse
    {
        // One generic message for every failure (unknown phone, wrong PIN, locked, disabled).
        $token = $this->userAuthService->login($request->input('phone'), $request->input('pin'));

        if (! $token) {
            return ApiResponse::error('Invalid phone or PIN', null, 401);
        }

        $user = $this->userAuthService->getByPhone($request->input('phone'));

        return ApiResponse::success(['user' => new UserResource($user), 'token' => $token], 'Login successful');
    }

    /**
     * Logout a user.
     */
    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->userAuthService->logout($user);

        return ApiResponse::success(null, 'Logout successful');
    }

    /**
     * Request OTP for PIN reset.
     */
    public function requestPinResetOtp(Request $request): JsonResponse
    {
        // Format check only: the same answer is given whether or not the number is registered,
        // so this endpoint cannot be used to find out who uses Yathra.
        $request->validate(['phone' => 'required|string|regex:/^[0-9]{10,15}$/']);

        if ($this->userAuthService->getByPhone($request->input('phone'))) {
            $otp = $this->otpService->generateOtpForPinReset($request->input('phone'));

            // TODO: send $otp->plainOtp by SMS here before enabling auth.pin_reset_otp_enabled.
            // Never return the OTP in the response.
        }

        return ApiResponse::success(
            [
                'phone'      => $request->input('phone'),
                'expires_at' => now()->addMinutes(10),
            ],
            'If this number is registered, an OTP has been sent.'
        );
    }

    /**
     * Verify OTP
     */
    public function verifyOtp(UserVerifyOtpRequest $request): JsonResponse
    {
        $phone = $request->input('phone');
        $otp   = $request->input('otp');

        if (! $this->otpService->verifyOtp($phone, $otp)) {
            return ApiResponse::error('Invalid or expired OTP', null, 400);
        }

        return ApiResponse::success(null, 'OTP Verified successfully');
    }

    /**
     * Verify OTP and reset PIN.
     */
    public function resetPin(UserResetPinRequest $request): JsonResponse
    {
        $phone = $request->input('phone');
        $otp   = $request->input('otp');

        if (! $this->otpService->verifiedOtp($phone, $otp)) {
            return ApiResponse::error('Invalid or expired OTP', null, 400);
        }

        $user = $this->userAuthService->resetPin($phone, $request->input('new_pin'));

        if (! $user) {
            return ApiResponse::error('User not found', null, 404);
        }

        $this->otpService->deleteOtps($phone);

        return ApiResponse::success(new UserResource($user), 'PIN reset successfully');
    }

    /**
     * Get current user.
     */
    public function getCurrentUser(Request $request): JsonResponse
    {
        $user = $request->user()->loadCount('suggestions')->loadSum('rewards', 'points');

        return ApiResponse::success(new UserResource($user), 'User retrieved successfully');
    }
}
