<?php

namespace app\service;

use app\common\AuthContext;
use app\exception\BusinessException;
use think\facade\Db;

class PermissionService
{
    public function codesForUser(int $userId): array
    {
        $roleIds = Db::name('user_role')->alias('ur')
            ->join('role r', 'r.id = ur.role_id AND r.status = 1 AND r.deleted_at IS NULL')
            ->where('ur.user_id', $userId)
            ->whereNull('ur.deleted_at')
            ->column('ur.role_id');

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

    public function menuTreeForUser(int $userId): array
    {
        $allowedCodes = array_flip($this->codesForUser($userId));
        $allRows = Db::name('permission')
            ->where('status', 1)
            ->whereNull('deleted_at')
            ->order('sort')
            ->order('id')
            ->select()
            ->toArray();

        $byId = [];
        foreach ($allRows as $row) {
            $byId[(int) $row['id']] = $row;
        }

        $allowedIds = [];
        foreach ($allRows as $row) {
            if (!isset($allowedCodes[$row['perm_code']])) {
                continue;
            }
            $nodeId = (int) $row['id'];
            $guard = [];
            while ($nodeId > 0 && !isset($guard[$nodeId])) {
                $guard[$nodeId] = true;
                $allowedIds[$nodeId] = true;
                $nodeId = isset($byId[$nodeId]) ? (int) $byId[$nodeId]['parent_id'] : 0;
            }
        }

        $rows = array_values(array_filter(
            $allRows,
            static fn (array $row): bool => isset($allowedIds[(int) $row['id']])
        ));
        return $this->buildTree($rows, 0);
    }

    private function buildTree(array $rows, int $parentId): array
    {
        $tree = [];
        foreach ($rows as $row) {
            if ((int) $row['parent_id'] !== $parentId) {
                continue;
            }
            $children = $this->buildTree($rows, (int) $row['id']);
            if ($children !== []) {
                $row['children'] = $children;
            }
            $tree[] = $row;
        }
        return $tree;
    }
}
