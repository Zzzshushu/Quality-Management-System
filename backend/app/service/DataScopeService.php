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

        return $this->roleScopes((int) $user['id']);
    }

    private function roleScopes(int $userId): array
    {
        $roleIds = Db::name('user_role')
            ->where('user_id', $userId)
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
        $user = AuthContext::user();
        if (!$user) {
            throw new BusinessException(401, '未登录或 Token 已失效');
        }

        return $this->applyScope($query, $this->scopeFor($user), $deptField, $selfField ?: $ownerField);
    }

    public function scopeFor(array $user): array
    {
        $userId = (int) $user['id'];
        $deptId = (int) ($user['dept_id'] ?? 0);
        $scope = min($this->roleScopes($userId));
        $deptIds = match ($scope) {
            2 => $deptId > 0 ? [$deptId] : [],
            3 => $this->deptAndChildren($deptId),
            default => [],
        };
        sort($deptIds);

        return ['type' => $scope, 'departments' => $deptIds, 'user_id' => $userId];
    }

    public function applyScope(Query $query, array $scope, string $deptField, string $ownerField): Query
    {
        return match ($scope['type']) {
            1 => $query,
            2, 3 => $scope['departments'] === []
                ? $query->whereRaw('1 = 0')
                : $query->whereIn($deptField, $scope['departments']),
            default => $query->where($ownerField, $scope['user_id']),
        };
    }

    public function canAccessOwner(int $ownerId): bool
    {
        $deptId = Db::name('user')->where('id', $ownerId)->whereNull('deleted_at')->value('dept_id');
        return $this->canAccessDept($deptId === null ? null : (int) $deptId, $ownerId);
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
            return $userDeptId > 0 && $deptId === $userDeptId;
        }
        if ($scope === 3) {
            return $deptId !== null && in_array($deptId, $this->deptAndChildren($userDeptId), true);
        }
        return false;
    }
}
