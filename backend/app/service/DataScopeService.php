<?php

namespace app\service;

use app\common\AuthContext;
use app\exception\BusinessException;
use think\db\Query;
use think\facade\Db;

class DataScopeService
{
    public function currentRoleScopes(): array
    {
        $user = AuthContext::user();
        if (!$user) {
            throw new BusinessException(401, '未登录或 Token 已失效');
        }

        $roleIds = Db::name('user_role')
            ->where('user_id', (int) $user['id'])
            ->whereNull('deleted_at')
            ->column('role_id');

        if ($roleIds === []) {
            return [4];
        }

        $scopes = Db::name('role')
            ->whereIn('id', $roleIds)
            ->where('status', 1)
            ->whereNull('deleted_at')
            ->column('data_scope');

        return $scopes === [] ? [4] : array_map('intval', $scopes);
    }

    public function broadestScope(): int
    {
        $roles = $this->currentRoleScopes();
        return $roles === [] ? 4 : min($roles);
    }

    public function apply(
        Query $query,
        string $deptField = 'dept_id',
        string $ownerField = 'created_by',
        string $selfField = ''
    ): Query {
        $scope = $this->broadestScope();
        if ($scope === 1) {
            return $query;
        }

        $user = AuthContext::user();
        $userId = (int) $user['id'];
        $userDeptId = isset($user['dept_id']) && $user['dept_id'] !== null
            ? (int) $user['dept_id']
            : 0;

        if ($scope === 2) {
            return $query->where($deptField, $userDeptId);
        }

        if ($scope === 3) {
            $deptIds = $this->deptAndChildren($userDeptId);
            return $deptIds === []
                ? $query->where($deptField, 0)
                : $query->whereIn($deptField, $deptIds);
        }

        return $query->where($selfField !== '' ? $selfField : $ownerField, $userId);
    }

    public function deptAndChildren(int $deptId): array
    {
        if ($deptId <= 0) {
            return [];
        }

        $rows = Db::name('dept')
            ->whereNull('deleted_at')
            ->field('id,parent_id')
            ->select()
            ->toArray();

        $result = [$deptId];
        $queue = [$deptId];
        while ($queue !== []) {
            $parent = array_shift($queue);
            foreach ($rows as $row) {
                $id = (int) $row['id'];
                if ((int) $row['parent_id'] === $parent && !in_array($id, $result, true)) {
                    $result[] = $id;
                    $queue[] = $id;
                }
            }
        }

        return $result;
    }
    public function canAccessDept(?int $deptId, int $ownerId = 0): bool
    {
        $scope = $this->broadestScope();
        if ($scope === 1) {
            return true;
        }
        $user = \app\common\AuthContext::user();
        if (!$user) {
            return false;
        }
        if ($scope === 4) {
            return $ownerId === (int) $user['id'];
        }
        $userDeptId = isset($user['dept_id']) && $user['dept_id'] !== null ? (int) $user['dept_id'] : 0;
        if ($scope === 2) {
            return $deptId !== null && $deptId === $userDeptId;
        }
        if ($scope === 3) {
            return $deptId !== null && in_array($deptId, $this->deptAndChildren($userDeptId), true);
        }
        return false;
    }
}
