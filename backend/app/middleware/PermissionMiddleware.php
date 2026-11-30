<?php

namespace app\middleware;

use app\service\PermissionService;
use think\Request;
use think\Response;

class PermissionMiddleware
{
    public function handle(Request $request, \Closure $next, string $permission): Response
    {
        (new PermissionService())->assert($permission);
        return $next($request);
    }
}
