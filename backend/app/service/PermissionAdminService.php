<?php

namespace app\service;

use app\exception\BusinessException;
use think\facade\Db;

class PermissionAdminService
{
    public function save(array $data, int $operatorId): array
    {
        $id = (int) ($data['id'] ?? 0);
        $parentId = (int) ($data['parent_id'] ?? 0);
        $code = trim((string) ($data['perm_code'] ?? ''));
        $name = trim((string) ($data['perm_name'] ?? ''));
        $type = (int) ($data['perm_type'] ?? 2);
        if (!preg_match('/^[a-z][a-z0-9_:.-]{2,127}$/', $code)) {
            throw new BusinessException(422, '权限标识格式不正确');
        }
        if ($name === '' || mb_strlen($name) > 64 || !in_array($type, [1, 2], true)) {
            throw new BusinessException(422, '权限名称或类型不正确');
        }
        if ($parentId > 0 && !Db::name('permission')->where('id', $parentId)->whereNull('deleted_at')->find()) {
            throw new BusinessException(422, '父级权限不存在');
        }
        if ($id > 0 && ($id === $parentId || $this->hasAncestor($parentId, $id))) {
            throw new BusinessException(422, '不能将权限移动到自身或下级节点');
        }
        $duplicate = Db::name('permission')->where('perm_code', $code)->whereNull('deleted_at');
        if ($id > 0) {
            $duplicate->where('id', '<>', $id);
        }
        if ($duplicate->find()) {
            throw new BusinessException(422, '权限标识已存在');
        }

        $fields = [
            'parent_id' => $parentId,
            'perm_type' => $type,
            'perm_name' => $name,
            'perm_code' => $code,
            'path' => trim((string) ($data['path'] ?? '')) ?: null,
            'component' => trim((string) ($data['component'] ?? '')) ?: null,
            'icon' => trim((string) ($data['icon'] ?? '')) ?: null,
            'sort' => (int) ($data['sort'] ?? 0),
            'status' => ((int) ($data['status'] ?? 1) === 1 ? 1 : 0),
            'updated_by' => $operatorId,
        ];
        if ($id > 0) {
            if (!Db::name('permission')->where('id', $id)->whereNull('deleted_at')->find()) {
                throw new BusinessException(4004, '权限不存在');
            }
            Db::name('permission')->where('id', $id)->update($fields);
        } else {
            $fields['created_by'] = $operatorId;
            $id = (int) Db::name('permission')->insertGetId($fields);
        }
        return Db::name('permission')->where('id', $id)->find();
    }

    public function delete(int $id, int $operatorId): void
    {
        if (!Db::name('permission')->where('id', $id)->whereNull('deleted_at')->find()) {
            throw new BusinessException(4004, '权限不存在');
        }
        if (Db::name('permission')->where('parent_id', $id)->whereNull('deleted_at')->count() > 0) {
            throw new BusinessException(4009, '权限存在下级节点，不能删除');
        }
        if (Db::name('role_permission')->where('permission_id', $id)->whereNull('deleted_at')->count() > 0) {
            throw new BusinessException(4009, '权限仍被角色使用，不能删除');
        }
        Db::name('permission')->where('id', $id)->update([
            'status' => 0,
            'deleted_at' => date('Y-m-d H:i:s'),
            'updated_by' => $operatorId,
        ]);
    }

    private function hasAncestor(int $nodeId, int $ancestorId): bool
    {
        $visited = [];
        while ($nodeId > 0 && !isset($visited[$nodeId])) {
            if ($nodeId === $ancestorId) {
                return true;
            }
            $visited[$nodeId] = true;
            $row = Db::name('permission')->where('id', $nodeId)->whereNull('deleted_at')->find();
            $nodeId = $row ? (int) $row['parent_id'] : 0;
        }
        return false;
    }
}
