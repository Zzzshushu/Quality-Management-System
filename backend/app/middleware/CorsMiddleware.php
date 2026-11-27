<?php

namespace app\middleware;

use think\Request;
use think\Response;

class CorsMiddleware
{
    public function handle(Request $request, \Closure $next): Response
    {
        $headers = [
            'Access-Control-Allow-Origin' => $request->header('origin', '*'),
            'Access-Control-Allow-Headers' => 'Authorization, Content-Type, token',
            'Access-Control-Allow-Methods' => 'GET, POST, OPTIONS',
            'Access-Control-Max-Age' => '86400',
        ];

        if (strtoupper($request->method()) === 'OPTIONS') {
            return Response::create('', 'html', 204)->header($headers);
        }

        return $next($request)->header($headers);
    }
}

