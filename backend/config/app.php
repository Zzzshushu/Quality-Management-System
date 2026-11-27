<?php

return [
    'app_debug' => (bool) env('APP_DEBUG', false),
    'app_trace' => (bool) env('APP_TRACE', false),
    'default_timezone' => env('APP_TIMEZONE', 'Asia/Shanghai'),
    'jwt_secret' => (string) env('JWT_SECRET', ''),
    'jwt_ttl' => (int) env('JWT_TTL', 7200),
    'jwt_issuer' => 'qms',
    'exception_handle' => \app\exception\ExceptionHandle::class,
];

