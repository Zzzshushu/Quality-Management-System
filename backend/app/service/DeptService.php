<?php

namespace app\service;

use app\exception\BusinessException;
use think\facade\Db;

class DeptService
{
    public function tree(): array
    {
        $rows = Db::name('dept')
            ->whereNull('deleted_at')
            ->order('sort')
            ->order('id')
            ->select()
            ->toArray();
        return $this->buildTree($rows, 0);
    }

    public function save(array $data, int $operatorId): array
    {
        $id = (int) ($data['id'] ?? 0);
        $parentId = (int) ($data['parent_id'] ?? 0);
        $code = trim((string) ($data['dept_code'] ?? ''));
        $name = trim((string) ($data['dept_name'] ?? ''));
        if (!preg_match('/^[A-Za-z0-9_-]{2,64}$/', $code)) {
            throw new BusinessException(422, '部门编码需为 2-64 位字母、数字、_ 或 -');
        }
        if ($name === '' || mb_strlen($name) > 128) {
            throw new BusinessException(422, '部门名称不能为空且不能超过 128 位');
        }
        if ($parentId > 0 && !Db::name('dept')->where('id', $parentId)->whereNull('deleted_at')->find()) {
            throw new BusinessException(422, '上级部门不存在');
        }

        $duplicate = Db::name('dept')->where('dept_code', $code)->whereNull('deleted_at');
        if ($id > 0) {
            $duplicate->where('id', '<>', $id);
            if ($id === $parentId || in_array($id, (new DataScopeService())->deptAndChildren($parentId), true)) {
                throw new BusinessException(422, '不能将部门移动到自身或下级部门');
            }
        }
        if ($duplicate->find()) {
            throw new BusinessException(422, '部门编码已存在');
        }

        $fields = [
            'parent_id' => $parentId,
            'dept_code' => $code,
            'dept_name' => $name,
            'leader' => trim((string) ($data['leader'] ?? '')) ?: null,
            'sort' => (int) ($data['sort'] ?? 0),
            'status' => ((int) ($data['status'] ?? 1) === 1 ? 1 : 0),
            'updated_by' => $operatorId,
        ];

        if ($id > 0) {
            if (!Db::name('dept')->where('id', $id)->whereNull('deleted_at')->find()) {
                throw new BusinessException(4004, '部门不存在');
            }
            Db::name('dept')->where('id', $id)->update($fields);
        } else {
            $fields['created_by'] = $operatorId;
            $id = (int) Db::name('dept')->insertGetId($fields);
        }

        return Db::name('dept')->where('id', $id)->find();
    }

    public function delete(int $id, int $operatorId): void
    {
        if (!Db::name('dept')->where('id', $id)->whereNull('deleted_at')->find()) {
            throw new BusinessException(4004, '部门不存在');
        }
        if (Db::name('dept')->where('parent_id', $id)->whereNull('deleted_at')->count() > 0) {
            throw new BusinessException(4009, '部门存在下级部门，不能删除');
        }
        if (Db::name('user')->where('dept_id', $id)->whereNull('deleted_at')->count() > 0) {
            throw new BusinessException(4009, '部门仍有关联用户，不能删除');
        }

        Db::name('dept')->where('id', $id)->update([
            'status' => 0,
            'deleted_at' => date('Y-m-d H:i:s'),
            'updated_by' => $operatorId,
        ]);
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
