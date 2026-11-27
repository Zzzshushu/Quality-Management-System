<?php

namespace app\middleware;

use app\common\AuthContext;
use think\facade\Db;
use think\facade\Log;
use think\Request;
use think\Response;
use Throwable;

class AuditLogMiddleware
{
    public function handle(Request $request, \Closure $next): Response
    {
        $startedAt = microtime(true);
        $response = $next($request);

        try {
            $user = AuthContext::user();
            $path = trim((string) $request->pathinfo(), '/');
            $segments = $path === '' ? [] : explode('/', $path);
            $module = $segments[1] ?? ($segments[0] ?? 'unknown');
            $action = $segments === [] ? 'unknown' : end($segments);

            $params = $request->param();
            foreach (['password', 'token', 'authorization'] as $sensitiveKey) {
                unset($params[$sensitiveKey]);
            }

            $body = json_decode((string) $response->getContent(), true);
            Db::name('operation_log')->insert([
                'user_id' => $user['id'] ?? null,
                'module' => $module,
                'action' => $action,
                'method' => strtoupper($request->method()),
                'url' => mb_substr('/' . $path, 0, 255),
                'ip' => (string) $request->ip(),
                'params' => mb_substr(
                    (string) json_encode(
                        $params,
                        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                    ),
                    0,
                    60000
                ),
                'result_code' => is_array($body) ? ($body['code'] ?? null) : null,
                'cost_ms' => (int) round((microtime(true) - $startedAt) * 1000),
            ]);
        } catch (Throwable $exception) {
            Log::warning('Audit log failed: ' . $exception->getMessage());
        }

        return $response;
    }
}