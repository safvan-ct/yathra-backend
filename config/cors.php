<?php

/*
|--------------------------------------------------------------------------
| Cross-Origin Resource Sharing (CORS)
|--------------------------------------------------------------------------
| Only the origins listed in CORS_ALLOWED_ORIGINS (comma-separated, exact
| scheme + host + port, e.g. https://yathra.example.com) may call the API
| from a browser. The API uses Bearer tokens, not cookies, so credentials
| are not shared cross-origin.
*/

return [

    'paths'                    => ['api/*'],

    'allowed_methods'          => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],

    'allowed_origins'          => array_values(array_filter(array_map('trim', explode(',', (string) env('CORS_ALLOWED_ORIGINS', ''))))),

    'allowed_origins_patterns' => [],

    'allowed_headers'          => ['Accept', 'Authorization', 'Content-Type', 'X-App-Key', 'X-Requested-With'],

    'exposed_headers'          => ['Retry-After', 'X-RateLimit-Limit', 'X-RateLimit-Remaining'],

    'max_age'                  => 3600,

    'supports_credentials'     => false,

];
