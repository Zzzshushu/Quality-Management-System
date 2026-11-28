<?php

namespace app\middleware;

use app\common\ApiResponse;
use think\facade\Cache;
use think\facade\Log;
use think\Request;
use think\Response;
use Throwable;

class RequestRateLimitMiddleware
{
    public function handle(Request $request, \Closure $next): Response
    {
        $config = (array) config('security.rate_limit', []);
        if (($config['enabled'] ?? true) !== true || strtoupper($request->method()) === 'OPTIONS') {
            return $next($request);
        }

        $path = trim((string) $request->pathinfo(), '/');
        if (in_array($path, (array) ($config['exclude_paths'] ?? []), true)) {
            return $next($request);
        }

        $window = max(1, (int) ($config['window_seconds'] ?? 60));
        $isLogin = $path === 'api/login';
        $limit = max(0, (int) ($config[$isLogin ? 'login_limit' : 'default_limit'] ?? 0));
        if ($limit === 0) {
            return $next($request);
        }

        $now = time();
        $windowId = intdiv($now, $window);
        $bucket = $isLogin ? 'login' : 'api';
        $cacheKey = 'request-rate:' . sha1($bucket . '|' . (string) $request->ip() . '|' . $windowId);

        try {
            $count = (int) Cache::get($cacheKey, 0);
            if ($count === 0) {
                Cache::set($cacheKey, 1, $window);
                $count = 1;
            } else {
                $count = (int) Cache::inc($cacheKey);
            }
        } catch (Throwable $exception) {
            Log::warning('Rate limiter cache unavailable: ' . $exception->getMessage());
            return $next($request);
        }

        $retryAfter = $window - ($now % $window);
        $headers = [
            'X-RateLimit-Limit' => (string) $limit,
            'X-RateLimit-Remaining' => (string) max(0, $limit - $count),
        ];
        if ($count > $limit) {
            return ApiResponse::error(429, '请求过于频繁，请稍后重试')->header(
                $headers + ['Retry-After' => (string) $retryAfter]
            );
        }

        return $next($request)->header($headers);
    }
}
