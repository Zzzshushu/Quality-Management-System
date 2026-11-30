<?php

namespace app\service;

use app\exception\BusinessException;
use think\facade\Db;

class MasterDataService
{
    private const RESOURCES = [
        'supplier' => [
            'table' => 'supplier', 'code' => 'supplier_code', 'name' => 'supplier_name',
            'search' => ['supplier_code', 'supplier_name', 'short_name', 'contact'],
            'fields' => ['supplier_code', 'supplier_name', 'short_name', 'category', 'grade', 'contact', 'phone', 'email', 'address', 'tax_no', 'status', 'audit_date', 'remark'],
            'ints' => ['status'], 'dates' => ['audit_date'],
        ],
        'material' => [
            'table' => 'material', 'code' => 'material_code', 'name' => 'material_name',
            'search' => ['material_code', 'material_name', 'spec'],
            'fields' => ['material_code', 'material_name', 'spec', 'unit', 'category', 'key_flag', 'supplier_id', 'risk_level', 'status'],
            'ints' => ['key_flag', 'supplier_id', 'risk_level', 'status'], 'dates' => [],
        ],
        'product' => [
            'table' => 'product', 'code' => 'product_code', 'name' => 'product_name',
            'search' => ['product_code', 'product_name', 'model'],
            'fields' => ['product_code', 'product_name', 'model', 'unit', 'customer_id', 'status'],
            'ints' => ['customer_id', 'status'], 'dates' => [],
        ],
        'customer' => [
            'table' => 'customer', 'code' => 'customer_code', 'name' => 'customer_name',
            'search' => ['customer_code', 'customer_name', 'contact'],
            'fields' => ['customer_code', 'customer_name', 'contact', 'phone', 'email', 'address', 'level', 'status'],
            'ints' => ['status'], 'dates' => [],
        ],
        'process' => [
            'table' => 'process', 'code' => 'process_code', 'name' => 'process_name',
            'search' => ['process_code', 'process_name', 'workshop'],
            'fields' => ['process_code', 'process_name', 'workshop', 'seq', 'special_flag', 'status'],
            'ints' => ['seq', 'special_flag', 'status'], 'dates' => [],
        ],
        'defect' => [
            'table' => 'defect_code', 'code' => 'defect_code', 'name' => 'defect_name',
            'search' => ['defect_code', 'defect_name', 'category'],
            'fields' => ['defect_code', 'defect_name', 'category', 'parent_id', 'level', 'status'],
            'ints' => ['parent_id', 'level', 'status'], 'dates' => [],
        ],
    ];

    public function list(string $resource, array $filters, int $page, int $pageSize): array
    {
        $config = $this->config($resource);
        $query = Db::name($config['table'])->whereNull('deleted_at');
        $keyword = trim((string) ($filters['keyword'] ?? ''));
        if ($keyword !== '') {
            $query->where(function ($q) use ($config, $keyword): void {
                foreach ($config['search'] as $index => $field) {
                    if ($index === 0) {
                        $q->whereLike($field, '%' . $keyword . '%');
                    } else {
                        $q->whereLike($field, '%' . $keyword . '%', 'OR');
                    }
                }
            });
        }
        if (isset($filters['status']) && $filters['status'] !== '') {
            $query->where('status', (int) $filters['status']);
        }
        if ($resource === 'material' && isset($filters['supplier_id']) && $filters['supplier_id'] !== '') {
            $query->where('supplier_id', (int) $filters['supplier_id']);
        }
        if ($resource === 'product' && isset($filters['customer_id']) && $filters['customer_id'] !== '') {
            $query->where('customer_id', (int) $filters['customer_id']);
        }
        if ($resource === 'defect' && isset($filters['parent_id']) && $filters['parent_id'] !== '') {
            $query->where('parent_id', (int) $filters['parent_id']);
        }

        $total = (clone $query)->count();
        if ($resource === 'defect' && (string) ($filters['tree'] ?? '1') === '1') {
            $rows = $query->order('level')->order('defect_code')->select()->toArray();
            return [$this->buildTree($rows, 0), count($rows), true];
        }

        $order = $resource === 'process' ? 'seq' : 'id';
        $rows = $query->order($order)->order('id', 'desc')->page($page, $pageSize)->select()->toArray();
        $this->attachNames($resource, $rows);
        return [$rows, $total, false];
    }

    public function detail(string $resource, int $id): array
    {
        $config = $this->config($resource);
        $row = Db::name($config['table'])->where('id', $id)->whereNull('deleted_at')->find();
        if (!$row) {
            throw new BusinessException(4004, '数据不存在');
        }
        $rows = [$row];
        $this->attachNames($resource, $rows);
        return $rows[0];
    }

    public function save(string $resource, array $data, int $operatorId): array
    {
        $config = $this->config($resource);
        $id = (int) ($data['id'] ?? 0);
        $codeField = $config['code'];
        $nameField = $config['name'];
        $code = trim((string) ($data[$codeField] ?? ''));
        $name = trim((string) ($data[$nameField] ?? ''));
        if ($code === '' || mb_strlen($code) > 64) {
            throw new BusinessException(422, '业务编码不能为空且不能超过 64 位');
        }
        if ($name === '' || mb_strlen($name) > 128) {
            throw new BusinessException(422, '名称不能为空且不能超过 128 位');
        }

        $duplicate = Db::name($config['table'])->where($codeField, $code)->whereNull('deleted_at');
        if ($id > 0) {
            $duplicate->where('id', '<>', $id);
        }
        if ($duplicate->find()) {
            throw new BusinessException(422, '业务编码已存在');
        }

        $fields = [];
        $optionalIntFields = ['supplier_id', 'customer_id'];
        $emptyIntDefaults = [
            'key_flag' => 0,
            'risk_level' => 1,
            'seq' => 0,
            'special_flag' => 0,
            'parent_id' => 0,
            'status' => 1,
        ];
        foreach ($config['fields'] as $field) {
            if (!array_key_exists($field, $data)) {
                continue;
            }
            $value = $data[$field];
            if (in_array($field, $config['ints'], true)) {
                if ($value === '' || $value === null) {
                    $value = in_array($field, $optionalIntFields, true)
                        ? null
                        : ($emptyIntDefaults[$field] ?? 0);
                } else {
                    $value = (int) $value;
                }
            } elseif (in_array($field, $config['dates'], true)) {
                $value = trim((string) $value) ?: null;
            } else {
                $value = trim((string) $value);
                $value = $value === '' ? null : $value;
            }
            $fields[$field] = $value;
        }
        $fields[$codeField] = $code;
        $fields[$nameField] = $name;
        $fields['updated_by'] = $operatorId;

        $this->validateResource($resource, $fields, $id);

        if ($id > 0) {
            if (!Db::name($config['table'])->where('id', $id)->whereNull('deleted_at')->find()) {
                throw new BusinessException(4004, '数据不存在');
            }
            Db::name($config['table'])->where('id', $id)->update($fields);
        } else {
            $fields['created_by'] = $operatorId;
            $id = (int) Db::name($config['table'])->insertGetId($fields);
        }

        return $this->detail($resource, $id);
    }

    public function delete(string $resource, int $id, int $operatorId): void
    {
        $config = $this->config($resource);
        if (!Db::name($config['table'])->where('id', $id)->whereNull('deleted_at')->find()) {
            throw new BusinessException(4004, '数据不存在');
        }
        if ($resource === 'defect' && Db::name('defect_code')->where('parent_id', $id)->whereNull('deleted_at')->count() > 0) {
            throw new BusinessException(4009, '不良代码存在下级节点，不能删除');
        }
        Db::name($config['table'])->where('id', $id)->update([
            'status' => 0,
            'deleted_at' => date('Y-m-d H:i:s'),
            'updated_by' => $operatorId,
        ]);
    }

    private function config(string $resource): array
    {
        if (!isset(self::RESOURCES[$resource])) {
            throw new BusinessException(4004, '基础数据类型不存在');
        }
        return self::RESOURCES[$resource];
    }

    private function validateResource(string $resource, array &$fields, int $id): void
    {
        $status = (int) ($fields['status'] ?? 1);
        $maxStatus = $resource === 'supplier' ? 4 : 1;
        if ($status < ($resource === 'supplier' ? 1 : 0) || $status > $maxStatus) {
            throw new BusinessException(422, '状态值不正确');
        }
        $fields['status'] = $status;

        if ($resource === 'supplier' && !empty($fields['grade']) && !in_array($fields['grade'], ['A', 'B', 'C', 'D'], true)) {
            throw new BusinessException(422, '供应商等级只能为 A/B/C/D');
        }
        if (
            $resource === 'material' && !empty($fields['supplier_id'])
            && !Db::name('supplier')->where('id', (int) $fields['supplier_id'])->whereNull('deleted_at')->find()
        ) {
            throw new BusinessException(422, '默认供应商不存在');
        }
        if ($resource === 'material') {
            if (!in_array((int) ($fields['key_flag'] ?? 0), [0, 1], true)) {
                throw new BusinessException(422, '关键件标识只能为 0 或 1');
            }
            if (!in_array((int) ($fields['risk_level'] ?? 1), [1, 2, 3], true)) {
                throw new BusinessException(422, '物料风险等级只能为 1、2 或 3');
            }
        }
        if (
            $resource === 'product' && !empty($fields['customer_id'])
            && !Db::name('customer')->where('id', (int) $fields['customer_id'])->whereNull('deleted_at')->find()
        ) {
            throw new BusinessException(422, '客户不存在');
        }
        if ($resource === 'process') {
            if ((int) ($fields['seq'] ?? 0) < 0) {
                throw new BusinessException(422, '工序顺序不能小于 0');
            }
            if (!in_array((int) ($fields['special_flag'] ?? 0), [0, 1], true)) {
                throw new BusinessException(422, '特殊过程标识只能为 0 或 1');
            }
        }
        if ($resource === 'defect') {
            $parentId = (int) ($fields['parent_id'] ?? 0);
            $level = 1;
            if ($parentId > 0) {
                if ($id > 0 && ($parentId === $id || $this->isDefectDescendant($parentId, $id))) {
                    throw new BusinessException(422, '不能将不良代码移动到自身或下级节点');
                }
                $parent = Db::name('defect_code')->where('id', $parentId)->whereNull('deleted_at')->find();
                if (!$parent) {
                    throw new BusinessException(422, '父级不良代码不存在');
                }
                $level = (int) $parent['level'] + 1;
            }
            $fields['parent_id'] = $parentId;
            $fields['level'] = $level;
        }
    }

    private function isDefectDescendant(int $nodeId, int $ancestorId): bool
    {
        $visited = [];
        while ($nodeId > 0 && !isset($visited[$nodeId])) {
            if ($nodeId === $ancestorId) {
                return true;
            }
            $visited[$nodeId] = true;
            $row = Db::name('defect_code')->where('id', $nodeId)->whereNull('deleted_at')->find();
            $nodeId = $row ? (int) $row['parent_id'] : 0;
        }
        return false;
    }

    private function attachNames(string $resource, array &$rows): void
    {
        if ($rows === []) {
            return;
        }
        $supplierMap = [];
        $customerMap = [];
        if ($resource === 'material') {
            $ids = array_values(array_unique(array_filter(array_map(static fn (array $row): int => (int) ($row['supplier_id'] ?? 0), $rows))));
            if ($ids !== []) {
                foreach (Db::name('supplier')->whereIn('id', $ids)->whereNull('deleted_at')->field('id,supplier_name')->select()->toArray() as $row) {
                    $supplierMap[(int) $row['id']] = $row['supplier_name'];
                }
            }
            foreach ($rows as &$row) {
                $row['supplier_name'] = $supplierMap[(int) ($row['supplier_id'] ?? 0)] ?? null;
            }
        }
        if ($resource === 'product') {
            $ids = array_values(array_unique(array_filter(array_map(static fn (array $row): int => (int) ($row['customer_id'] ?? 0), $rows))));
            if ($ids !== []) {
                foreach (Db::name('customer')->whereIn('id', $ids)->whereNull('deleted_at')->field('id,customer_name')->select()->toArray() as $row) {
                    $customerMap[(int) $row['id']] = $row['customer_name'];
                }
            }
            foreach ($rows as &$row) {
                $row['customer_name'] = $customerMap[(int) ($row['customer_id'] ?? 0)] ?? null;
            }
        }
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
