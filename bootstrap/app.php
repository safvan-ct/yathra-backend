<?php

use App\Http\Resources\ApiResponse;
use App\Services\SecurityEventService;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Validation\UnauthorizedException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        api: __DIR__ . '/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Every response: security headers + request/slow-query metrics (stored after the response is sent).
        $middleware->append([
            \App\Http\Middleware\SecurityHeaders::class,
            \App\Http\Middleware\RecordRequestMetrics::class,
        ]);

        // API only: optional X-App-Key check (API_APP_KEY_REQUIRED).
        $middleware->api(prepend: [
            \App\Http\Middleware\RequireAppKey::class,
        ]);

        $middleware->alias([
            'role'          => \App\Http\Middleware\CheckRole::class,
            'permission'    => \App\Http\Middleware\CheckPermission::class,
            'fleet'         => \App\Http\Middleware\EnsureFleetOwner::class,
            'depot'         => \App\Http\Middleware\EnsureDepotStaff::class,
            'pin-reset-otp' => \App\Http\Middleware\EnsurePinResetOtpEnabled::class,
            'abilities'     => \Laravel\Sanctum\Http\Middleware\CheckAbilities::class,
            'ability'       => \Laravel\Sanctum\Http\Middleware\CheckForAnyAbility::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $isApi = fn (Request $request) => $request->is('api/*') || $request->expectsJson();

        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $isApi($request));

        // Everything below returns the ApiResponse envelope: { status: false, message, errors }.

        $exceptions->render(function (ValidationException $e, Request $request) use ($isApi) {
            if ($isApi($request)) {
                return ApiResponse::error($e->getMessage(), $e->errors(), $e->status);
            }
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) use ($isApi) {
            if ($isApi($request)) {
                app(SecurityEventService::class)->record(SecurityEventService::UNAUTHENTICATED, null, [], 300);
                return ApiResponse::error('Please log in again.', null, 401);
            }
        });

        $exceptions->render(function (UnauthorizedException $e, Request $request) use ($isApi) {
            if ($isApi($request)) {
                return ApiResponse::error('Unauthorized', $e->getMessage(), 401);
            }
        });

        $exceptions->render(function (ThrottleRequestsException $e, Request $request) use ($isApi) {
            app(SecurityEventService::class)->record(SecurityEventService::RATE_LIMITED, null, ['route' => SecurityEventService::currentRoute()], 60);

            if ($isApi($request)) {
                return ApiResponse::error('Too many requests. Please wait a moment and try again.', null, 429)
                    ->withHeaders($e->getHeaders());
            }

            // Admin panel login form: show the message on the form instead of a bare 429 page.
            if ($request->is('backend/login')) {
                $seconds = (int) ($e->getHeaders()['Retry-After'] ?? 60);
                return back()->withErrors(['email' => "Too many login attempts. Please try again in {$seconds} seconds."])->onlyInput('email');
            }
        });

        // 403 / 404 / 405 / other HTTP errors (AuthorizationException and ModelNotFound arrive here already converted).
        $exceptions->render(function (HttpExceptionInterface $e, Request $request) use ($isApi) {
            if ($isApi($request)) {
                $status  = $e->getStatusCode();
                $message = match ($status) {
                    403     => $e->getMessage() ?: 'You do not have permission to perform this action',
                    404     => 'Not found',
                    405     => 'Method not allowed',
                    default => $e->getMessage() ?: 'Request failed',
                };

                return ApiResponse::error($message, null, $status)->withHeaders($e->getHeaders());
            }
        });

        // Unexpected errors: never leak stack traces, SQL or file paths when APP_DEBUG=false.
        $exceptions->render(function (Throwable $e, Request $request) use ($isApi) {
            if ($isApi($request) && ! config('app.debug')) {
                return ApiResponse::error('Something went wrong on our side. Please try again later.', null, 500);
            }
        });
    })->create();
