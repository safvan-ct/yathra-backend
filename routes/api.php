<?php

use App\Http\Controllers\Api\V1\Admin\SuggestionController as AdminSuggestionController;
use App\Http\Controllers\Api\V1\BusController;
use App\Http\Controllers\Api\V1\CityController;
use App\Http\Controllers\Api\V1\DistrictController;
use App\Http\Controllers\Api\V1\Fleet;
use App\Http\Controllers\Api\V1\OperatorController;
use App\Http\Controllers\Api\V1\RewardController;
use App\Http\Controllers\Api\V1\RouteNodeController;
use App\Http\Controllers\Api\V1\StaffAuthController;
use App\Http\Controllers\Api\V1\StateController;
use App\Http\Controllers\Api\V1\StationController;
use App\Http\Controllers\Api\V1\SuggestionController;
use App\Http\Controllers\Api\V1\TransitRouteController;
use App\Http\Controllers\Api\V1\TripController;
use App\Http\Controllers\Api\V1\TrustController;
use App\Http\Controllers\Api\V1\UserAuthController;
use Illuminate\Support\Facades\Route;

/*
| Rate limits (config/security.php, limiters in AppServiceProvider::configureRateLimiting):
|   api-public 600/min per IP · app-login 10/min per phone, 30/min per IP · api-read 120/min per user · api-write 30/min per user
|   api-suggestions 10/hour per user · api-register 5/min per IP
| Staff API tokens carry the "staff" ability; user tokens carry "user".
*/

Route::prefix('v1')->group(function () {
    // GUEST (public, rate-limited per IP)
    Route::middleware('throttle:api-public')->group(function () {
        // show is public too: the app's results page needs stop names after a refresh or shared link
        Route::apiResource('stations', StationController::class)->only(['index', 'show']);
        Route::get('trips/buses', [TripController::class, 'buses']);
        Route::get('stations/{id}/trips', [TripController::class, 'atStation'])->whereNumber('id');

        // Public routes for buses, trips and route nodes tracking (no auth needed)
        Route::apiResource('buses', BusController::class)->only(['index', 'show']);
        Route::get('trips', [TripController::class, 'index']);
        Route::get('trips/{id}', [TripController::class, 'show'])->whereNumber('id');
        Route::get('routes/{route}/nodes', [RouteNodeController::class, 'index'])->whereNumber('route');
    });

    // User Authentication Routes (Mobile - Phone + PIN)
    Route::prefix('user')->group(function () {
        Route::post('/register', [UserAuthController::class, 'register'])->middleware('throttle:api-register');
        Route::post('/login', [UserAuthController::class, 'login'])->middleware('throttle:app-login');

        // Off until OTPs can be sent by SMS (config auth.pin_reset_otp_enabled)
        Route::middleware(['pin-reset-otp', 'throttle:5,1,pin-reset'])->group(function () {
            Route::post('/request-pin-reset-otp', [UserAuthController::class, 'requestPinResetOtp']);
            Route::post('/verify-otp', [UserAuthController::class, 'verifyOtp']);
            Route::post('/reset-pin', [UserAuthController::class, 'resetPin']);
        });

        Route::middleware(['auth:sanctum', 'throttle:api-read'])->group(function () {
            Route::post('/logout', [UserAuthController::class, 'logout']);
            Route::get('/me', [UserAuthController::class, 'getCurrentUser']);
        });
    });

    // Staff Authentication Routes (Email-based)
    Route::prefix('staff')->group(function () {
        Route::post('/login', [StaffAuthController::class, 'login'])->middleware('throttle:10,1,staff-login');

        Route::middleware(['auth:sanctum', 'abilities:staff', 'throttle:api-read'])->group(function () {
            Route::post('/logout', [StaffAuthController::class, 'logout']);
            Route::get('/me', [StaffAuthController::class, 'getCurrentStaff']);
        });
    });

    // Bus owner app (yathra-fleat). "fleet" = owner linked to an active operator; data is scoped to that operator.
    Route::prefix('fleet')->group(function () {
        Route::post('/login', [Fleet\AuthController::class, 'login'])->middleware('throttle:app-login');

        Route::middleware(['auth:sanctum', 'abilities:fleet', 'throttle:api-read'])->group(function () {
            Route::post('/logout', [Fleet\AuthController::class, 'logout']);
            Route::get('/me', [Fleet\AuthController::class, 'me']);
        });

        // Own PIN: its own tight limit on top of the sign-in lock (a wrong current PIN counts towards it).
        Route::post('/change-pin', [Fleet\AuthController::class, 'changePin'])->middleware(['auth:sanctum', 'abilities:fleet', 'throttle:5,1,fleet-change-pin']);

        Route::middleware(['auth:sanctum', 'fleet', 'throttle:api-read'])->group(function () {
            Route::get('dashboard', [Fleet\DayController::class, 'dashboard']);
            Route::get('day', [Fleet\DayController::class, 'show']);
            Route::get('buses', [Fleet\BusController::class, 'index']);
            Route::get('buses/{id}', [Fleet\BusController::class, 'show'])->whereNumber('id');
            Route::get('crew', [Fleet\CrewController::class, 'index']);
            Route::get('trips', [Fleet\TripController::class, 'index']);
            Route::get('substitutions', [Fleet\SubstitutionController::class, 'index']);
            Route::get('documents', [Fleet\DocumentController::class, 'index']);
            Route::get('services', [Fleet\ServiceController::class, 'index']);
            Route::get('money', [Fleet\MoneyController::class, 'show']);
        });

        Route::middleware(['auth:sanctum', 'fleet', 'throttle:api-write'])->whereNumber('id')->group(function () {
            Route::post('buses', [Fleet\BusController::class, 'store']);
            Route::put('buses/{id}', [Fleet\BusController::class, 'update']);
            Route::delete('buses/{id}', [Fleet\BusController::class, 'destroy']);
            Route::put('buses/{id}/crew', [Fleet\BusController::class, 'assignCrew']);

            Route::post('crew', [Fleet\CrewController::class, 'store']);
            Route::put('crew/{id}', [Fleet\CrewController::class, 'update']);
            Route::delete('crew/{id}', [Fleet\CrewController::class, 'destroy']);

            Route::post('trips', [Fleet\TripController::class, 'store']);
            Route::put('trips/{id}', [Fleet\TripController::class, 'update']);
            Route::delete('trips/{id}', [Fleet\TripController::class, 'destroy']);

            Route::put('trips/{id}/day-status', [Fleet\DayController::class, 'saveStatus']);
            Route::delete('trips/{id}/day-status', [Fleet\DayController::class, 'undoStatus']);

            Route::post('substitutions', [Fleet\SubstitutionController::class, 'store']);
            Route::delete('substitutions/{id}', [Fleet\SubstitutionController::class, 'destroy']);

            Route::post('documents', [Fleet\DocumentController::class, 'store']);
            Route::put('documents/{id}', [Fleet\DocumentController::class, 'update']);
            Route::delete('documents/{id}', [Fleet\DocumentController::class, 'destroy']);

            Route::post('services', [Fleet\ServiceController::class, 'store']);
            Route::put('services/{id}', [Fleet\ServiceController::class, 'update']);
            Route::delete('services/{id}', [Fleet\ServiceController::class, 'destroy']);

            Route::post('entries', [Fleet\MoneyController::class, 'store']);
            Route::put('entries/{id}', [Fleet\MoneyController::class, 'update']);
            Route::delete('entries/{id}', [Fleet\MoneyController::class, 'destroy']);
        });

        // Depot staff (Government operators): trips passing their station, and their own depot's timetable.
        Route::prefix('depot')->middleware(['auth:sanctum', 'depot', 'throttle:api-read'])->group(function () {
            Route::get('day', [Fleet\DepotController::class, 'day']);
            Route::get('schedules', [Fleet\DepotController::class, 'index']);
            Route::get('schedules/draft', [Fleet\DepotController::class, 'draft']);
            Route::get('buses', [Fleet\DepotController::class, 'buses']);
        });
        Route::prefix('depot')->middleware(['auth:sanctum', 'depot', 'throttle:api-write'])->whereNumber('id')->group(function () {
            Route::post('schedules', [Fleet\DepotController::class, 'store']);
            Route::put('schedules/{id}', [Fleet\DepotController::class, 'update']);
            Route::delete('schedules/{id}', [Fleet\DepotController::class, 'destroy']);
            Route::put('trips/{id}/day-status', [Fleet\DepotController::class, 'saveStatus']);
            Route::delete('trips/{id}/day-status', [Fleet\DepotController::class, 'undoStatus']);
            Route::put('schedules/{id}/cancel', [Fleet\DepotController::class, 'cancelDay']);
            Route::delete('schedules/{id}/cancel', [Fleet\DepotController::class, 'undoCancelDay']);
            Route::put('schedules/{id}/bus', [Fleet\DepotController::class, 'setBus']);
            Route::delete('schedules/{id}/bus', [Fleet\DepotController::class, 'removeBus']);
        });
    });

    // Signed-in reads (users and staff)
    Route::middleware(['auth:sanctum', 'throttle:api-read'])->group(function () {
        Route::apiResource('states', StateController::class)->only(['index', 'show']);
        Route::apiResource('districts', DistrictController::class)->only(['index', 'show']);
        Route::apiResource('cities', CityController::class)->only(['index', 'show']);

        Route::apiResource('operators', OperatorController::class)->only(['index', 'show']);
        Route::apiResource('routes', TransitRouteController::class)->only(['index', 'show']);

        Route::get('trips/active', [TripController::class, 'active']);
        Route::get('trips/today', [TripController::class, 'today']);
        Route::get('trips/day/{dayIndex}', [TripController::class, 'byDay'])->where('dayIndex', '[0-6]');

        Route::apiResource('suggestions', SuggestionController::class)->only(['index', 'show']);

        Route::prefix('rewards')->group(function () {
            Route::get('points', [RewardController::class, 'getPoints']);
            Route::get('history', [RewardController::class, 'history']);
            Route::get('leaderboard', [RewardController::class, 'leaderboard']);
        });

        Route::prefix('trust')->group(function () {
            Route::get('profile', [TrustController::class, 'profile']);
            Route::get('leaderboard', [TrustController::class, 'leaderboard']);
        });
    });

    // User writes: suggestions (extra hourly cap on new ones)
    Route::middleware(['auth:sanctum', 'throttle:api-write'])->group(function () {
        Route::post('suggestions', [SuggestionController::class, 'store'])->middleware('throttle:api-suggestions')->name('suggestions.store');
        Route::delete('suggestions/{suggestion}', [SuggestionController::class, 'destroy'])->name('suggestions.destroy');
    });

    // Staff writes (role checks only pass for active Staff with a "staff" token)
    Route::middleware(['auth:sanctum', 'role:admin,staff', 'throttle:api-write'])->group(function () {
        Route::apiResource('states', StateController::class)->except(['index', 'show']);
        Route::apiResource('districts', DistrictController::class)->except(['index', 'show']);
        Route::apiResource('cities', CityController::class)->except(['index', 'show']);
        Route::apiResource('stations', StationController::class)->except(['index', 'show']);

        Route::apiResource('operators', OperatorController::class)->except(['index', 'show']);
        Route::apiResource('buses', BusController::class)->except(['index', 'show']);
        Route::apiResource('routes', TransitRouteController::class)->except(['index', 'show']);

        Route::post('routes/{route}/nodes', [RouteNodeController::class, 'store']);
        Route::put('routes/{route}/nodes/{id}', [RouteNodeController::class, 'update']);
        Route::delete('routes/{route}/nodes/{id}', [RouteNodeController::class, 'destroy']);

        Route::apiResource('trips', TripController::class)->only(['store', 'update', 'destroy']);

        Route::get('admin/suggestions', [AdminSuggestionController::class, 'index']);
        Route::get('admin/suggestions/{id}', [AdminSuggestionController::class, 'show']);
        Route::post('admin/suggestions/{id}/review', [AdminSuggestionController::class, 'review']);
    });
});
