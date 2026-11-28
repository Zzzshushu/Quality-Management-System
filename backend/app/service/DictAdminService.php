<?php

namespace app\service;

use app\exception\BusinessException;
use think\facade\Db;

class DictAdminService
{
    public function types(array $filters, int $page, int $pageSize): array
    {
        $query = Db::name('dict_type')->whereNull('deleted_at');
        $keyword = trim((string) ($filters['keyword'] ?? ''));
        if ($keyword !== '') {
            $query->where(function ($q) use ($keyword): void {
                $q->whereLike('dict_code', '%' . $keyword . '%')
                    ->whereLike('dict_name', '%' . $keyword . '%', 'OR');
            });
        }
        $total = (clone $query)->count();
        $list = $query->order('id')->page($page, $pageSize)->select()->toArray();
        foreach ($list as &$item) {
            $item['item_count'] = Db::name('dict_item')
                ->where('dict_code', $item['dict_code'])
                ->whereNull('deleted_at')
                ->count();
        }
        return [$list, $total];
    }

    public function saveType(array $data, int $operatorId): array
    {
        $id = (int) ($data['id'] ?? 0);
        $code = trim((string) ($data['dict_code'] ?? ''));
        $name = trim((string) ($data['dict_name'] ?? ''));
        if (!preg_match('/^[a-z][a-z0-9_]{1,63}$/', $code)) {
            throw new BusinessException(422, '字典编码需为小写字母、数字或下划线');
        }
        if ($name === '' || mb_strlen($name) > 128) {
            throw new BusinessException(422, '字典名称不能为空且不能超过 128 位');
        }
        $duplicate = Db::name('dict_type')->where('dict_code', $code)->whereNull('deleted_at');
        if ($id > 0) {
            $duplicate->where('id', '<>', $id);
        }
        if ($duplicate->find()) {
            throw new BusinessException(422, '字典编码已存在');
        }

        $fields = [
            'dict_code' => $code,
            'dict_name' => $name,
            'status' => ((int) ($data['status'] ?? 1) === 1 ? 1 : 0),
            'updated_by' => $operatorId,
        ];
        if ($id > 0) {
            $old = Db::name('dict_type')->where('id', $id)->whereNull('deleted_at')->find();
            if (!$old) {
                throw new BusinessException(4004, '字典类型不存在');
            }
            if ($old['dict_code'] !== $code) {
                Db::name('dict_item')->where('dict_code', $old['dict_code'])->whereNull('deleted_at')->update([
                    'dict_code' => $code,
                    'updated_by' => $operatorId,
                ]);
            }
            Db::name('dict_type')->where('id', $id)->update($fields);
        } else {
            $fields['created_by'] = $operatorId;
            $id = (int) Db::name('dict_type')->insertGetId($fields);
        }
        return Db::name('dict_type')->where('id', $id)->find();
    }

    public function deleteType(int $id, int $operatorId): void
    {
        $type = Db::name('dict_type')->where('id', $id)->whereNull('deleted_at')->find();
        if (!$type) {
            throw new BusinessException(4004, '字典类型不存在');
        }
        if (Db::name('dict_item')->where('dict_code', $type['dict_code'])->whereNull('deleted_at')->count() > 0) {
            throw new BusinessException(4009, '字典类型下仍有字典项，不能删除');
        }
        Db::name('dict_type')->where('id', $id)->update([
            'status' => 0,
            'deleted_at' => date('Y-m-d H:i:s'),
            'updated_by' => $operatorId,
        ]);
    }

    public function items(string $dictCode): array
    {
        if ($dictCode === '') {
            throw new BusinessException(422, 'dict_code 不能为空');
        }
        return Db::name('dict_item')
            ->where('dict_code', $dictCode)
            ->where('status', 1)
            ->whereNull('deleted_at')
            ->order('sort')
            ->order('id')
            ->select()
            ->toArray();
    }

    public function publicItems(string $dictCode): array
    {
        $code = trim($dictCode);
        if ($code === '') {
            throw new BusinessException(422, 'dict_code 不能为空');
        }
        $type = Db::name('dict_type')->where('dict_code', $code)
            ->where('status', 1)->whereNull('deleted_at')->find();
        if (!$type) {
            throw new BusinessException(4004, '字典不存在');
        }
        return Db::name('dict_item')->where('dict_code', $code)
            ->where('status', 1)->whereNull('deleted_at')
            ->field('item_value,item_label,sort')->order('sort')->select()->toArray();
    }

    public function saveItem(array $data, int $operatorId): array
    {
        $id = (int) ($data['id'] ?? 0);
        $dictCode = trim((string) ($data['dict_code'] ?? ''));
        $value = trim((string) ($data['item_value'] ?? ''));
        $label = trim((string) ($data['item_label'] ?? ''));
        if (!Db::name('dict_type')->where('dict_code', $dictCode)->whereNull('deleted_at')->find()) {
            throw new BusinessException(422, '字典类型不存在');
        }
        if ($value === '' || mb_strlen($value) > 64 || $label === '' || mb_strlen($label) > 128) {
            throw new BusinessException(422, '字典值和显示文本不能为空');
        }
        $duplicate = Db::name('dict_item')->where('dict_code', $dictCode)->where('item_value', $value)->whereNull('deleted_at');
        if ($id > 0) {
            $duplicate->where('id', '<>', $id);
        }
        if ($duplicate->find()) {
            throw new BusinessException(422, '同一字典下的字典值不能重复');
        }

        $fields = [
            'dict_code' => $dictCode,
            'item_value' => $value,
            'item_label' => $label,
            'sort' => (int) ($data['sort'] ?? 0),
            'status' => ((int) ($data['status'] ?? 1) === 1 ? 1 : 0),
            'updated_by' => $operatorId,
        ];
        if ($id > 0) {
            if (!Db::name('dict_item')->where('id', $id)->whereNull('deleted_at')->find()) {
                throw new BusinessException(4004, '字典项不存在');
            }
            Db::name('dict_item')->where('id', $id)->update($fields);
        } else {
            $fields['created_by'] = $operatorId;
            $id = (int) Db::name('dict_item')->insertGetId($fields);
        }
        return Db::name('dict_item')->where('id', $id)->find();
    }

    public function deleteItem(int $id, int $operatorId): void
    {
        if (!Db::name('dict_item')->where('id', $id)->whereNull('deleted_at')->find()) {
            throw new BusinessException(4004, '字典项不存在');
        }
        Db::name('dict_item')->where('id', $id)->update([
            'status' => 0,
            'deleted_at' => date('Y-m-d H:i:s'),
            'updated_by' => $operatorId,
        ]);
    }
}
