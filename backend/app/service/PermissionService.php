<?php

namespace app\service;

use app\common\AuthContext;
use app\exception\BusinessException;
use think\facade\Db;

class PermissionService
{
    public function codesForUser(int $userId): array
    {
        $roleIds = Db::name('user_role')
            ->where('user_id', $userId)
            ->whereNull('deleted_at')
            ->column('role_id');

        if ($roleIds === []) {
            return [];
        }

        $permissionIds = Db::name('role_permission')
            ->whereIn('role_id', $roleIds)
            ->whereNull('deleted_at')
            ->column('permission_id');

        if ($permissionIds === []) {
            return [];
        }

        return Db::name('permission')
            ->whereIn('id', $permissionIds)
            ->where('status', 1)
            ->whereNull('deleted_at')
            ->order('sort')
            ->column('perm_code');
    }

    public function assert(string $permissionCode): void
    {
        $user = AuthContext::user();
        if (!$user) {
            throw new BusinessException(401, '未登录或 Token 已失效');
        }

        if (!in_array($permissionCode, $this->codesForUser((int) $user['id']), true)) {
            throw new BusinessException(403, '无权限');
        }
    }
}

