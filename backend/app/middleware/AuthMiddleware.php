<?php

namespace app\middleware;

use app\common\AuthContext;
use app\exception\BusinessException;
use app\service\TokenService;
use think\facade\Db;
use think\Request;
use think\Response;

class AuthMiddleware
{
    public function handle(Request $request, \Closure $next): Response
    {
        $authorization = (string) $request->header('authorization', '');
        $token = (string) $request->header('token', '');
        $queryToken = (string) $request->get('token', '');

        if (str_starts_with($authorization, 'Bearer ')) {
            $token = substr($authorization, 7);
        }
        if ($token === '') {
            $token = $queryToken;
        }

        if ($token === '') {
            throw new BusinessException(401, '未登录或 Token 已失效');
        }

        $payload = (new TokenService())->decode($token);
        $user = Db::name('user')
            ->where('id', (int) ($payload['uid'] ?? 0))
            ->where('status', 1)
            ->whereNull('deleted_at')
            ->find();

        if (!$user) {
            throw new BusinessException(401, '用户不存在或已停用');
        }

        unset($user['password']);
        AuthContext::set($user, $payload, $token);

        try {
            return $next($request);
        } finally {
            AuthContext::clear();
        }
    }
}

