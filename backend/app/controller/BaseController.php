<?php

namespace app\controller;

use app\common\AuthContext;
use app\exception\BusinessException;
use app\service\PermissionService;
use think\App;
use think\Request;

abstract class BaseController
{
    protected App $app;
    protected Request $request;

    public function __construct(App $app)
    {
        $this->app = $app;
        $this->request = $app->request;
    }

    protected function userId(): int
    {
        $user = AuthContext::user();
        if (!$user) {
            throw new BusinessException(401, '未登录或 Token 已失效');
        }

        return (int) $user['id'];
    }

    protected function requirePermission(string $permissionCode): void
    {
        (new PermissionService())->assert($permissionCode);
    }
}

