<?php

use App\Http\Controllers\Backend\ActivityLogController;
use App\Http\Controllers\Backend\Auth\LoginController;
use App\Http\Controllers\Backend\BusController;
use App\Http\Controllers\Backend\CustomerController;
use App\Http\Controllers\Backend\DashboardController;
use App\Http\Controllers\Backend\MonitoringController;
use App\Http\Controllers\Backend\OperatorController;
use App\Http\Controllers\Backend\PermissionController;
use App\Http\Controllers\Backend\ProfileController;
use App\Http\Controllers\Backend\RemovedController;
use App\Http\Controllers\Backend\RoleController;
use App\Http\Controllers\Backend\StaffController;
use App\Http\Controllers\Backend\SuggestionController;
use App\Http\Controllers\Backend\TransitRouteController;
use App\Http\Controllers\Backend\TripController;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

Route::get('login', [LoginController::class, 'create'])->name('login');

Route::prefix('backend')->name('backend.')->group(function () {
    Route::get('login', [LoginController::class, 'create'])->name('login');
    Route::post('login', [LoginController::class, 'store'])->middleware('throttle:panel-login');
});

Route::get('/backend/dashboard', [DashboardController::class, 'index'])->middleware(['auth:staff'])->name('backend.dashboard');

Route::prefix('backend')->name('backend.')->middleware(['auth:staff'])->group(function () {
    Route::post('logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('password', [ProfileController::class, 'password'])->name('password.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // Access control: Staff, Roles, Permissions and Activity Logs: admin + developer;
    // transit data and the Suggestion Hub need an active role. Dashboard and profile: any staff login.
    // Permission Routes
    Route::prefix('permissions')->name('permissions.')->middleware('role:admin,developer')->group(function () {
        Route::get('/', [PermissionController::class, 'index'])->name('index');
        Route::get('/datatable', [PermissionController::class, 'datatable'])->name('datatable');
        Route::get('/form/{id?}', [PermissionController::class, 'form'])->name('form');
        Route::post('/', [PermissionController::class, 'store'])->name('store');
        Route::put('/{id}', [PermissionController::class, 'update'])->name('update');
        Route::delete('/{id}', [PermissionController::class, 'destroy'])->name('destroy');
    });

    // Role Routes
    Route::prefix('roles')->name('roles.')->middleware('role:admin,developer')->group(function () {
        Route::get('/', [RoleController::class, 'index'])->name('index');
        Route::get('/datatable', [RoleController::class, 'datatable'])->name('datatable');
        Route::get('/form/{id?}', [RoleController::class, 'form'])->name('form');
        Route::post('/', [RoleController::class, 'store'])->name('store');
        Route::put('/{id}', [RoleController::class, 'update'])->name('update');
        Route::delete('/{id}', [RoleController::class, 'destroy'])->name('destroy');
    });

    // Staff Routes
    Route::prefix('staffs')->name('staffs.')->middleware('role:admin,developer')->group(function () {
        Route::get('/', [StaffController::class, 'index'])->name('index');
        Route::get('/datatable', [StaffController::class, 'datatable'])->name('datatable');
        Route::get('/form/{id?}', [StaffController::class, 'form'])->name('form');
        Route::post('/', [StaffController::class, 'store'])->name('store');
        Route::put('/{id}', [StaffController::class, 'update'])->name('update');
        Route::patch('/toggle-status/{id}', [StaffController::class, 'toggleStatus'])->name('toggle-status');
        Route::delete('/{id}', [StaffController::class, 'destroy'])->name('destroy');
    });

    Route::middleware('role:admin,developer,staff')->group(function () {
        // Location Routes
        foreach (['states', 'districts', 'cities', 'stations'] as $type) {
            $controller = "App\\Http\\Controllers\\Backend\\" . ucfirst(Str::singular($type)) . "Controller";

            Route::prefix($type)->name($type . '.')->group(function () use ($controller) {
                Route::get('/', [$controller, 'index'])->name('index');
                Route::get('/datatable', [$controller, 'datatable'])->name('datatable');
                Route::get('/search', [$controller, 'search'])->name('search');
                Route::get('/form/{id?}', [$controller, 'form'])->name('form');
                Route::post('/', [$controller, 'store'])->name('store');
                Route::put('/{id}', [$controller, 'update'])->name('update');
                Route::patch('/toggle-status/{id}', [$controller, 'toggleStatus'])->name('toggle-status');
                Route::delete('/{id}', [$controller, 'destroy'])->name('destroy');

                // Import Routes
                Route::post('/import', [$controller, 'import'])->name('import');
                Route::post('/import-preview', [$controller, 'importPreview'])->name('import.preview');
                Route::post('/import-commit', [$controller, 'importCommit'])->name('import.commit');
            });
        }

        // Transit Route Routes
        Route::prefix('transit-routes')->name('transit-routes.')->group(function () {
            Route::get('/', [TransitRouteController::class, 'index'])->name('index');
            Route::get('/datatable', [TransitRouteController::class, 'datatable'])->name('datatable');
            Route::get('/search', [TransitRouteController::class, 'search'])->name('search');
            Route::get('/create', [TransitRouteController::class, 'create'])->name('create');
            Route::get('/{id}/stops', [TransitRouteController::class, 'stops'])->whereNumber('id')->name('stops');
            Route::get('/{id}/edit', [TransitRouteController::class, 'edit'])->whereNumber('id')->name('edit');
            Route::post('/', [TransitRouteController::class, 'store'])->name('store');
            Route::put('/{id}', [TransitRouteController::class, 'update'])->name('update');
            Route::patch('/toggle-status/{id}', [TransitRouteController::class, 'toggleStatus'])->name('toggle-status');
            Route::delete('/{id}', [TransitRouteController::class, 'destroy'])->name('destroy');
        });

        // Operator Routes
        Route::prefix('operators')->name('operators.')->group(function () {
            Route::get('/', [OperatorController::class, 'index'])->name('index');
            Route::get('/datatable', [OperatorController::class, 'datatable'])->name('datatable');
            Route::get('/search', [OperatorController::class, 'search'])->name('search');
            Route::get('/form/{id?}', [OperatorController::class, 'form'])->name('form');
            Route::post('/', [OperatorController::class, 'store'])->name('store');
            Route::put('/{id}', [OperatorController::class, 'update'])->name('update');
            Route::patch('/toggle-status/{id}', [OperatorController::class, 'toggleStatus'])->name('toggle-status');
            Route::delete('/{id}', [OperatorController::class, 'destroy'])->name('destroy');
        });

        // Bus Routes
        Route::prefix('buses')->name('buses.')->group(function () {
            Route::get('/', [BusController::class, 'index'])->name('index');
            Route::get('/datatable', [BusController::class, 'datatable'])->name('datatable');
            Route::get('/form/{id?}', [BusController::class, 'form'])->name('form');
            Route::post('/', [BusController::class, 'store'])->name('store');
            Route::put('/{id}', [BusController::class, 'update'])->name('update');
            Route::patch('/toggle-status/{id}', [BusController::class, 'toggleStatus'])->name('toggle-status');
            Route::delete('/{id}', [BusController::class, 'destroy'])->name('destroy');
        });

        // Trip Routes
        Route::prefix('trips')->name('trips.')->group(function () {
            Route::get('/', [TripController::class, 'index'])->name('index');
            Route::get('/datatable', [TripController::class, 'datatable'])->name('datatable');
            Route::get('/form/{id?}', [TripController::class, 'form'])->name('form');
            Route::get('/bus/{busId}/list', [TripController::class, 'list'])->whereNumber('busId')->name('list');
            Route::post('/repeat', [TripController::class, 'repeat'])->name('repeat');
            Route::post('/', [TripController::class, 'store'])->name('store');
            Route::put('/{id}', [TripController::class, 'update'])->name('update');
            Route::patch('/toggle-status/{id}', [TripController::class, 'toggleStatus'])->name('toggle-status');
            Route::delete('/{id}', [TripController::class, 'destroy'])->name('destroy');
        });

        // Removed buses and trips (soft-deleted, e.g. by fleet owners) and restoring them
        Route::prefix('removed')->name('removed.')->group(function () {
            Route::get('/', [RemovedController::class, 'index'])->name('index');
            Route::get('/buses', [RemovedController::class, 'buses'])->name('buses');
            Route::get('/trips', [RemovedController::class, 'trips'])->name('trips');
            Route::patch('/buses/{id}/restore', [RemovedController::class, 'restoreBus'])->whereNumber('id')->name('restore-bus');
            Route::patch('/trips/{id}/restore', [RemovedController::class, 'restoreTrip'])->whereNumber('id')->name('restore-trip');
        });

        // Suggestion Routes
        Route::prefix('suggestions')->name('suggestions.')->group(function () {
            Route::get('/', [SuggestionController::class, 'index'])->name('index');
            Route::get('/list', [SuggestionController::class, 'getList'])->name('list');
            Route::post('/bulk-review', [SuggestionController::class, 'bulkReview'])->name('bulk-review');
            Route::get('/{id}', [SuggestionController::class, 'show'])->whereNumber('id')->name('show');
            Route::post('/{id}/review', [SuggestionController::class, 'review'])->whereNumber('id')->name('review');
            Route::get('/{id}/phone', [SuggestionController::class, 'phone'])->whereNumber('id')->name('phone');
        });
    }); // role:admin,developer,staff

    // Customers (app users): personal data, so admin + developer only
    Route::prefix('customers')->name('customers.')->middleware('role:admin,developer')->group(function () {
        Route::get('/', [CustomerController::class, 'index'])->name('index');
        Route::get('/datatable', [CustomerController::class, 'datatable'])->name('datatable');
        Route::get('/{id}', [CustomerController::class, 'show'])->whereNumber('id')->name('show');
        Route::get('/{id}/phone', [CustomerController::class, 'phone'])->whereNumber('id')->name('phone');
        Route::patch('/{id}/block', [CustomerController::class, 'block'])->whereNumber('id')->name('block');
        Route::patch('/{id}/unblock', [CustomerController::class, 'unblock'])->whereNumber('id')->name('unblock');
        Route::patch('/{id}/clear-lock', [CustomerController::class, 'clearLock'])->whereNumber('id')->name('clear-lock');
    });

    // Activity Log Routes
    Route::prefix('activity-logs')->name('activity-logs.')->middleware('role:admin,developer')->group(function () {
        Route::get('/', [ActivityLogController::class, 'index'])->name('index');
        Route::get('/datatable', [ActivityLogController::class, 'datatable'])->name('datatable');
        Route::get('/{id}', [ActivityLogController::class, 'show'])->name('show');
    });
});

// System Health (API performance, security events, database, usage) - admin and developer roles
Route::prefix('backend/monitoring')->name('backend.monitoring.')->middleware(['auth:staff', 'role:admin,developer'])->group(function () {
    Route::get('/', [MonitoringController::class, 'index'])->name('index');
});
