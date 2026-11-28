<?php

$corsOrigins = array_values(array_filter(array_map(
    'trim',
    explode(',', (string) env(
        'CORS_ALLOWED_ORIGINS',
        'http://127.0.0.1:5173,http://localhost:5173,http://127.0.0.1:5175,http://localhost:5175'
    ))
)));

$rateLimitEnabled = filter_var(
    env('RATE_LIMIT_ENABLED', true),
    FILTER_VALIDATE_BOOLEAN,
    FILTER_NULL_ON_FAILURE
) ?? true;

return [
    'cors' => [
        'allowed_origins' => $corsOrigins,
        'allowed_headers' => 'Authorization, Content-Type, Accept, X-Requested-With',
        'allowed_methods' => 'GET, POST, OPTIONS',
        'exposed_headers' => 'Content-Disposition, X-RateLimit-Limit, X-RateLimit-Remaining, Retry-After',
        'max_age' => 86400,
    ],
    'rate_limit' => [
        'enabled' => $rateLimitEnabled,
        'default_limit' => (int) env('RATE_LIMIT_DEFAULT', 1000),
        'login_limit' => (int) env('RATE_LIMIT_LOGIN', 30),
        'window_seconds' => (int) env('RATE_LIMIT_WINDOW', 60),
        'exclude_paths' => ['api/health'],
    ],
];
