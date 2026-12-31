<?php

/*
|--------------------------------------------------------------------------
| API security & monitoring settings
|--------------------------------------------------------------------------
| One place for token lifetimes, rate limits, the optional app key and the
| request/slow-query monitoring that feeds the backend "System Health" page.
*/

return [

    // Sanctum token lifetimes (minutes). Each login issues a fresh token.
    'tokens'     => [
        'user_minutes'  => (int) env('USER_TOKEN_MINUTES', 60 * 24 * 30), // 30 days
        'staff_minutes' => (int) env('STAFF_TOKEN_MINUTES', 60 * 12),     // 12 hours
    ],

    // Requests per window. Keyed by user id when signed in, otherwise by IP.
    'rate_limits' => [
        'public'      => (int) env('RATE_LIMIT_PUBLIC', 600),      // per minute, per IP (mobile networks put many phones behind one IP)
        'login'       => (int) env('RATE_LIMIT_LOGIN', 10),        // per minute, per phone number + IP
        'login_ip'    => (int) env('RATE_LIMIT_LOGIN_IP', 30),     // per minute, per IP
        'read'        => (int) env('RATE_LIMIT_READ', 120),        // per minute, per user
        'write'       => (int) env('RATE_LIMIT_WRITE', 30),        // per minute, per user
        'suggestions' => (int) env('RATE_LIMIT_SUGGESTIONS', 10),  // per hour, per user
        'register'    => (int) env('RATE_LIMIT_REGISTER', 5),      // per minute, per IP
        'panel_login' => (int) env('RATE_LIMIT_PANEL_LOGIN', 5),   // per minute, per email + IP
    ],

    // Largest page size any list endpoint will return.
    'max_per_page' => (int) env('API_MAX_PER_PAGE', 100),

    // Optional shared key sent by the official apps in the X-App-Key header.
    // A key shipped inside a web app is public, so this only filters casual bots.
    'app_key'    => [
        'required' => (bool) env('API_APP_KEY_REQUIRED', false),
        'keys'     => array_values(array_filter(array_map('trim', explode(',', (string) env('API_APP_KEYS', ''))))),
        'header'   => 'X-App-Key',
    ],

    // Send HSTS and generate https:// URLs. Turn on once the site is served over HTTPS.
    'force_https' => (bool) env('FORCE_HTTPS', false),

    // Request + query monitoring for the System Health dashboard.
    'monitoring' => [
        'enabled'        => (bool) env('MONITORING_ENABLED', true),
        'slow_query_ms'  => (int) env('MONITORING_SLOW_QUERY_MS', 300),
        'slow_request_ms'=> (int) env('MONITORING_SLOW_REQUEST_MS', 1000),
        'retention_days' => (int) env('MONITORING_RETENTION_DAYS', 30),
    ],

    // Audit log (activity_logs): rows older than this are pruned daily by model:prune.
    'activity_logs' => [
        'retention_days' => (int) env('ACTIVITY_LOG_RETENTION_DAYS', 365),
    ],

    // Attribute names that are never written to the activity log.
    'never_log'  => ['password', 'pin', 'otp', 'remember_token', 'token'],

    // Attribute names that are masked (last 4 characters kept) in the activity log.
    'mask_in_logs' => ['phone'],
];
