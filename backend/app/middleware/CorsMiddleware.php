<?php

namespace app\middleware;

use think\Request;
use think\Response;

class CorsMiddleware
{
    public function handle(Request $request, \Closure $next): Response
    {
        $origin = trim((string) $request->header('origin', ''));
        $allowedOrigins = (array) config('security.cors.allowed_origins', []);
        $originAllowed = $origin !== '' && in_array($origin, $allowedOrigins, true);

        $headers = [
            'Access-Control-Allow-Headers' => (string) config('security.cors.allowed_headers'),
            'Access-Control-Allow-Methods' => (string) config('security.cors.allowed_methods'),
            'Access-Control-Expose-Headers' => (string) config('security.cors.exposed_headers'),
            'Access-Control-Max-Age' => (string) config('security.cors.max_age', 86400),
            'Vary' => 'Origin',
        ];
        if ($originAllowed) {
            $headers['Access-Control-Allow-Origin'] = $origin;
        }

        if (strtoupper($request->method()) === 'OPTIONS') {
            return Response::create('', 'html', 204)->header($headers);
        }

        return $next($request)->header($headers);
    }
}

