<?php

namespace app\service;

use app\exception\BusinessException;
use think\facade\Db;

class RoleService
{
    public function list(array $filters, int $page, int $pageSize): array
    {
        $query = Db::name('role')->whereNull('deleted_at');
        $keyword = trim((string) ($filters['keyword'] ?? ''));
        if ($keyword !== '') {
            $query->where(function ($q) use ($keyword): void {
                $q->whereLike('role_code', '%' . $keyword . '%')
                    ->whereLike('role_name', '%' . $keyword . '%', 'OR');
            });
        }
        if (isset($filters['status']) && $filters['status'] !== '') {
            $query->where('status', (int) $filters['status']);
        }

        $total = (clone $query)->count();
        $list = $query
            ->order('sort')
            ->order('id')
            ->page($page, $pageSize)
            ->select()
            ->toArray();

        $ids = array_map(static fn (array $row): int => (int) $row['id'], $list);
        $counts = [];
        if ($ids !== []) {
            $rows = Db::name('user_role')
                ->whereIn('role_id', $ids)
                ->whereNull('deleted_at')
                ->field('role_id,COUNT(*) AS user_count')
                ->group('role_id')
                ->select()
                ->toArray();
            foreach ($rows as $row) {
                $counts[(int) $row['role_id']] = (int) $row['user_count'];
            }
        }
        foreach ($list as &$item) {
            $item['user_count'] = $counts[(int) $item['id']] ?? 0;
        }

        return [$list, $total];
    }

    public function detail(int $id): array
    {
        $role = Db::name('role')->where('id', $id)->whereNull('deleted_at')->find();
        if (!$role) {
            throw new BusinessException(4004, '角色不存在');
        }
        $role['permission_ids'] = Db::name('role_permission')
            ->where('role_id', $id)
            ->whereNull('deleted_at')
            ->column('permission_id');
        $role['user_count'] = Db::name('user_role')
            ->where('role_id', $id)
            ->whereNull('deleted_at')
            ->count();
        return $role;
    }

    public function save(array $data, int $operatorId): array
    {
        $id = (int) ($data['id'] ?? 0);
        $code = trim((string) ($data['role_code'] ?? ''));
        $name = trim((string) ($data['role_name'] ?? ''));
        if (!preg_match('/^[a-z][a-z0-9_]{1,63}$/', $code)) {
            throw new BusinessException(422, '角色编码需为小写字母、数字或下划线');
        }
        if ($name === '' || mb_strlen($name) > 64) {
            throw new BusinessException(422, '角色名称不能为空且不能超过 64 位');
        }
        $scope = (int) ($data['data_scope'] ?? 1);
        if (!in_array($scope, [1, 2, 3, 4], true)) {
            throw new BusinessException(422, '数据范围不正确');
        }

        $duplicate = Db::name('role')->where('role_code', $code)->whereNull('deleted_at');
        if ($id > 0) {
            $duplicate->where('id', '<>', $id);
        }
        if ($duplicate->find()) {
            throw new BusinessException(422, '角色编码已存在');
        }

        $existing = null;
        if ($id > 0) {
            $existing = Db::name('role')->where('id', $id)->whereNull('deleted_at')->find();
            if (!$existing) {
                throw new BusinessException(4004, '角色不存在');
            }
            if ($existing['role_code'] === 'admin' && ($code !== 'admin' || $scope !== 1)) {
                throw new BusinessException(4009, '系统管理员角色编码和数据范围不能修改');
            }
        }

        $fields = [
            'role_code' => $code,
            'role_name' => $name,
            'data_scope' => $scope,
            'sort' => (int) ($data['sort'] ?? 0),
            'status' => ((int) ($data['status'] ?? 1) === 1 ? 1 : 0),
            'remark' => trim((string) ($data['remark'] ?? '')) ?: null,
            'updated_by' => $operatorId,
        ];

        if ($id > 0) {
            Db::name('role')->where('id', $id)->update($fields);
        } else {
            $fields['created_by'] = $operatorId;
            $id = (int) Db::name('role')->insertGetId($fields);
        }

        return $this->detail($id);
    }

    public function delete(int $id, int $operatorId): void
    {
        $role = Db::name('role')->where('id', $id)->whereNull('deleted_at')->find();
        if (!$role) {
            throw new BusinessException(4004, '角色不存在');
        }
        if ($role['role_code'] === 'admin') {
            throw new BusinessException(4009, '系统管理员角色不能删除');
        }
        if (Db::name('user_role')->where('role_id', $id)->whereNull('deleted_at')->count() > 0) {
            throw new BusinessException(4009, '角色仍被用户使用，不能删除');
        }

        Db::transaction(function () use ($id, $operatorId): void {
            $now = date('Y-m-d H:i:s');
            Db::name('role')->where('id', $id)->update([
                'status' => 0,
                'deleted_at' => $now,
                'updated_by' => $operatorId,
            ]);
            Db::name('role_permission')->where('role_id', $id)->whereNull('deleted_at')->update([
                'deleted_at' => $now,
                'updated_by' => $operatorId,
            ]);
        });
    }

    public function grantPermissions(int $roleId, array $permissionIds, int $operatorId): array
    {
        $role = Db::name('role')->where('id', $roleId)->whereNull('deleted_at')->find();
        if (!$role) {
            throw new BusinessException(4004, '角色不存在');
        }
        if ($role['role_code'] === 'admin') {
            throw new BusinessException(4009, '系统管理员角色固定拥有全部权限');
        }

        $permissionIds = array_values(array_unique(array_filter(array_map('intval', $permissionIds), static fn (int $id): bool => $id > 0)));
        if ($permissionIds !== []) {
            $count = Db::name('permission')->whereIn('id', $permissionIds)->where('status', 1)->whereNull('deleted_at')->count();
            if ($count !== count($permissionIds)) {
                throw new BusinessException(422, '包含不存在或已停用的权限');
            }
        }

        Db::transaction(function () use ($roleId, $permissionIds, $operatorId): void {
            $now = date('Y-m-d H:i:s');
            $desired = array_flip($permissionIds);
            $existing = Db::name('role_permission')->where('role_id', $roleId)->select()->toArray();
            $known = [];
            foreach ($existing as $row) {
                $permissionId = (int) $row['permission_id'];
                $known[$permissionId] = true;
                if (isset($desired[$permissionId])) {
                    Db::name('role_permission')->where('id', (int) $row['id'])->update([
                        'deleted_at' => null,
                        'updated_by' => $operatorId,
                    ]);
                } elseif ($row['deleted_at'] === null) {
                    Db::name('role_permission')->where('id', (int) $row['id'])->update([
                        'deleted_at' => $now,
                        'updated_by' => $operatorId,
                    ]);
                }
            }
            foreach ($permissionIds as $permissionId) {
                if (!isset($known[$permissionId])) {
                    Db::name('role_permission')->insert([
                        'role_id' => $roleId,
                        'permission_id' => $permissionId,
                        'created_by' => $operatorId,
                        'updated_by' => $operatorId,
                    ]);
                }
            }
        });

        return $this->detail($roleId);
    }
}
