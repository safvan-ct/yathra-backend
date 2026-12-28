<?php
namespace App\Http\Controllers\Api\V1\Fleet;

use App\Http\Requests\Fleet\ChangePinRequest;
use App\Http\Requests\UserLoginRequest;
use App\Http\Resources\ApiResponse;
use App\Models\User;
use App\Services\UserAuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Bus owner and depot staff login (same phone + PIN as the passenger app, separate token). */
class AuthController
{
    public function __construct(protected UserAuthService $userAuthService) {}

    public function login(UserLoginRequest $request): JsonResponse
    {
        $token = $this->userAuthService->login($request->input('phone'), $request->input('pin'), UserAuthService::FLEET_APP);
        if (! $token) {
            return ApiResponse::error('Invalid phone or PIN', null, 401);
        }

        return ApiResponse::success(
            $this->profile($this->userAuthService->getByPhone($request->input('phone'))) + ['token' => $token],
            'Login successful'
        );
    }

    public function logout(Request $request): JsonResponse
    {
        $this->userAuthService->logout($request->user(), UserAuthService::FLEET_APP);

        return ApiResponse::success(null, 'Logout successful');
    }

    /** Change the signed-in user's PIN; other sessions are signed out, this one stays. */
    public function changePin(ChangePinRequest $request): JsonResponse
    {
        $this->userAuthService->changePin(
            $request->user(),
            $request->input('current_pin'),
            $request->input('pin'),
            $request->user()->currentAccessToken()?->id
        );

        return ApiResponse::success(null, 'PIN changed. Use the new PIN next time you sign in.');
    }

    // Works before an admin links the account: operator and depot are null until then.
    public function me(Request $request): JsonResponse
    {
        return ApiResponse::success($this->profile($request->user()), 'Owner retrieved');
    }

    protected function profile(User $user): array
    {
        $depot    = $user->depot?->is_active && $user->depot->operator?->is_active ? $user->depot : null;
        $operator = $depot ? $depot->operator : $user->operator;

        return [
            'user'     => $user->only(['id', 'name', 'phone']),
            'operator' => $operator && $operator->is_active ? $operator->only(['id', 'name', 'type', 'phone']) : null,
            // Set for depot staff only; their pages use fleet/depot/*.
            'depot'    => $depot ? $depot->only(['id', 'name', 'code']) + ['station' => $depot->station?->only(['id', 'name'])] : null,
        ];
    }
}
