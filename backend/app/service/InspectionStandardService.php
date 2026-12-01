<?php

namespace app\service;

use app\exception\BusinessException;
use think\facade\Db;

class InspectionStandardService
{
    private const TARGET_TABLES = [
        1 => 'material',
        2 => 'product',
        3 => 'process',
    ];

    public function inspectionItems(array $filters, int $page, int $pageSize): array
    {
        $query = Db::name('inspection_item')->whereNull('deleted_at');
        $keyword = trim((string) ($filters['keyword'] ?? ''));
        if ($keyword !== '') {
            $query->where(function ($q) use ($keyword): void {
                $q->where('item_code', 'like', '%' . $keyword . '%')
                    ->whereOr('item_name', 'like', '%' . $keyword . '%')
                    ->whereOr('standard_desc', 'like', '%' . $keyword . '%');
            });
        }
        foreach (['status', 'category'] as $field) {
            if (isset($filters[$field]) && $filters[$field] !== '') {
                $query->where($field, is_int($filters[$field]) ? $filters[$field] : trim((string) $filters[$field]));
            }
        }

        $total = (clone $query)->count();
        $rows = $query->order('status', 'desc')->order('item_code')
            ->page($page, $pageSize)->select()->toArray();

        return [$rows, $total];
    }

    public function samplingPlans(array $filters, int $page, int $pageSize): array
    {
        $query = Db::name('sampling_plan')->whereNull('deleted_at');
        $keyword = trim((string) ($filters['keyword'] ?? ''));
        if ($keyword !== '') {
            $query->where(function ($q) use ($keyword): void {
                $q->where('plan_code', 'like', '%' . $keyword . '%')
                    ->whereOr('plan_name', 'like', '%' . $keyword . '%')
                    ->whereOr('std_ref', 'like', '%' . $keyword . '%');
            });
        }
        if (isset($filters['status']) && $filters['status'] !== '') {
            $query->where('status', (int) $filters['status']);
        }

        $total = (clone $query)->count();
        $rows = $query->order('lot_min')->order('id')
            ->page($page, $pageSize)->select()->toArray();

        return [$rows, $total];
    }

    public function standards(array $filters, int $page, int $pageSize): array
    {
        $query = Db::name('inspection_standard')->whereNull('deleted_at');
        $keyword = trim((string) ($filters['keyword'] ?? ''));
        if ($keyword !== '') {
            $query->where(function ($q) use ($keyword): void {
                $q->where('std_no', 'like', '%' . $keyword . '%')
                    ->whereOr('std_name', 'like', '%' . $keyword . '%')
                    ->whereOr('version', 'like', '%' . $keyword . '%');
            });
        }
        foreach (['status', 'std_type', 'target_id'] as $field) {
            if (isset($filters[$field]) && $filters[$field] !== '') {
                $query->where($field, (int) $filters[$field]);
            }
        }

        $total = (clone $query)->count();
        $rows = $query->order('id', 'desc')->page($page, $pageSize)->select()->toArray();
        $this->attachStandardMetadata($rows);

        return [$rows, $total];
    }

    public function detail(int $id): array
    {
        $standard = $this->findStandard($id);
        $rows = [$standard];
        $this->attachStandardMetadata($rows);
        $standard = $rows[0];

        $items = Db::name('standard_item')
            ->where('standard_id', $id)
            ->whereNull('deleted_at')
            ->order('seq')->order('id')->select()->toArray();
        $this->attachItemMetadata($items);
        $standard['items'] = $items;

        return $standard;
    }

    public function save(array $data, int $operatorId): array
    {
        $id = (int) ($data['id'] ?? 0);
        $existing = $id > 0 ? $this->findStandard($id) : null;
        if ($existing && (int) $existing['status'] !== 1) {
            throw new BusinessException(4009, '只有草稿状态的 SIP 可以编辑');
        }

        $stdNo = trim((string) ($data['std_no'] ?? ''));
        $stdName = trim((string) ($data['std_name'] ?? ''));
        $stdType = (int) ($data['std_type'] ?? 0);
        $targetId = (int) ($data['target_id'] ?? 0);
        $version = trim((string) ($data['version'] ?? ''));
        if ($stdNo === '' || mb_strlen($stdNo) > 64) {
            throw new BusinessException(422, 'SIP 编号不能为空且不能超过 64 位');
        }
        if ($stdName === '' || mb_strlen($stdName) > 128) {
            throw new BusinessException(422, 'SIP 名称不能为空且不能超过 128 位');
        }
        if (!isset(self::TARGET_TABLES[$stdType])) {
            throw new BusinessException(422, 'SIP 类型只能为物料、产品或工序');
        }
        if ($targetId <= 0) {
            throw new BusinessException(422, 'SIP 适用对象不能为空');
        }
        if ($version === '' || mb_strlen($version) > 32) {
            throw new BusinessException(422, '版本号不能为空且不能超过 32 位');
        }
        $this->assertTargetExists($stdType, $targetId);

        $duplicateNo = Db::name('inspection_standard')->where('std_no', $stdNo)->whereNull('deleted_at');
        $duplicateVersion = Db::name('inspection_standard')
            ->where('std_type', $stdType)->where('target_id', $targetId)->where('version', $version)->whereNull('deleted_at');
        if ($id > 0) {
            $duplicateNo->where('id', '<>', $id);
            $duplicateVersion->where('id', '<>', $id);
        }
        if ($duplicateNo->find()) {
            throw new BusinessException(422, 'SIP 编号已存在');
        }
        if ($duplicateVersion->find()) {
            throw new BusinessException(422, '同一适用对象下版本号已存在');
        }

        $effectiveDate = $this->normalizeDate($data['effective_date'] ?? null);
        $documentId = (int) ($data['document_id'] ?? 0);
        $ownerId = (int) ($data['owner_id'] ?? 0) ?: $operatorId;
        $remark = trim((string) ($data['remark'] ?? ''));
        if (mb_strlen($remark) > 255) {
            throw new BusinessException(422, '备注不能超过 255 位');
        }
        if ($documentId > 0 && !Db::name('file_record')->where('id', $documentId)->whereNull('deleted_at')->find()) {
            throw new BusinessException(422, '关联文件不存在');
        }
        if (!Db::name('user')->where('id', $ownerId)->whereNull('deleted_at')->find()) {
            throw new BusinessException(422, '编制人不存在');
        }

        $details = $this->normalizeDetails($data['items'] ?? []);
        $fields = [
            'std_no' => $stdNo,
            'std_name' => $stdName,
            'std_type' => $stdType,
            'target_id' => $targetId,
            'version' => $version,
            'effective_date' => $effectiveDate,
            'status' => 1,
            'document_id' => $documentId > 0 ? $documentId : null,
            'owner_id' => $ownerId,
            'remark' => $remark !== '' ? $remark : null,
            'updated_by' => $operatorId,
        ];

        $savedId = Db::transaction(function () use ($id, $fields, $details, $operatorId): int {
            if ($id > 0) {
                if ((int) $this->findStandard($id, true)['status'] !== 1) {
                    throw new BusinessException(4009, '只有草稿状态的 SIP 可以编辑');
                }
                Db::name('inspection_standard')->where('id', $id)->update($fields);
                Db::name('standard_item')->where('standard_id', $id)->whereNull('deleted_at')->update([
                    'status' => 0,
                    'deleted_at' => date('Y-m-d H:i:s'),
                    'updated_by' => $operatorId,
                ]);
            } else {
                $fields['created_by'] = $operatorId;
                $id = (int) Db::name('inspection_standard')->insertGetId($fields);
            }
            foreach ($details as $detail) {
                $detail['standard_id'] = $id;
                $detail['created_by'] = $operatorId;
                $detail['updated_by'] = $operatorId;
                Db::name('standard_item')->insert($detail);
            }

            return $id;
        });

        return $this->detail($savedId);
    }

    public function publish(array $data, int $operatorId): array
    {
        $id = (int) ($data['id'] ?? 0);
        $targetStatus = (int) ($data['status'] ?? 0);
        if ($id <= 0) {
            throw new BusinessException(422, 'id 不能为空');
        }
        if (!in_array($targetStatus, [2, 3], true)) {
            throw new BusinessException(422, '发布状态只能为 2 发布或 3 作废');
        }

        $standard = $this->findStandard($id);
        if ($targetStatus === 2) {
            $effectiveDate = $this->normalizeDate($data['effective_date'] ?? null) ?: date('Y-m-d');
            Db::transaction(function () use ($id, $standard, $effectiveDate, $operatorId): void {
                $type = (int) $standard['std_type'];
                $targetId = (int) $standard['target_id'];
                $targetTable = self::TARGET_TABLES[$type] ?? null;
                if ($targetTable === null || !Db::name($targetTable)->where('id', $targetId)
                    ->whereNull('deleted_at')->where('status', 1)->lock(true)->find()) {
                    throw new BusinessException(4009, 'SIP 适用对象不存在或已停用');
                }
                $current = $this->findStandard($id, true);
                if ((int) $current['status'] !== 1) {
                    throw new BusinessException(4009, '只有草稿状态的 SIP 可以发布');
                }
                if ((int) $current['std_type'] !== $type || (int) $current['target_id'] !== $targetId) {
                    throw new BusinessException(4009, 'SIP 适用对象已变更，请刷新后重试');
                }
                if (Db::name('standard_item')->where('standard_id', $id)->whereNull('deleted_at')->count() === 0) {
                    throw new BusinessException(4009, 'SIP 至少包含一个检验项目后才能发布');
                }
                Db::name('inspection_standard')
                    ->where('std_type', $type)
                    ->where('target_id', $targetId)
                    ->where('id', '<>', $id)
                    ->where('status', 2)->whereNull('deleted_at')
                    ->update([
                        'status' => 3,
                        'updated_by' => $operatorId,
                    ]);
                Db::name('inspection_standard')->where('id', $id)->update([
                    'status' => 2,
                    'effective_date' => $effectiveDate,
                    'updated_by' => $operatorId,
                ]);
            });
        } else {
            $changed = Db::name('inspection_standard')->where('id', $id)->whereNull('deleted_at')
                ->where('status', 2)->update([
                    'status' => 3,
                    'updated_by' => $operatorId,
                ]);
            if ($changed !== 1) {
                throw new BusinessException(4009, '只有生效状态的 SIP 可以作废');
            }
        }

        return $this->detail($id);
    }

    private function normalizeDetails(mixed $rawItems): array
    {
        if (is_string($rawItems)) {
            $rawItems = json_decode($rawItems, true);
        }
        if (!is_array($rawItems) || $rawItems === []) {
            throw new BusinessException(422, 'SIP 至少需要一个检验项目');
        }

        $details = [];
        $seenItems = [];
        foreach (array_values($rawItems) as $index => $item) {
            if (!is_array($item)) {
                throw new BusinessException(422, '第 ' . ($index + 1) . ' 行检验项目格式不正确');
            }
            $itemId = (int) ($item['item_id'] ?? 0);
            if ($itemId <= 0) {
                throw new BusinessException(422, '第 ' . ($index + 1) . ' 行检验项目不能为空');
            }
            if (isset($seenItems[$itemId])) {
                throw new BusinessException(422, '同一 SIP 不能重复添加检验项目');
            }
            $seenItems[$itemId] = true;
            if (!Db::name('inspection_item')->where('id', $itemId)->where('status', 1)->whereNull('deleted_at')->find()) {
                throw new BusinessException(422, '第 ' . ($index + 1) . ' 行检验项目不存在或已停用');
            }

            $planId = (int) ($item['sample_plan_id'] ?? 0);
            if ($planId > 0 && !Db::name('sampling_plan')->where('id', $planId)->where('status', 1)->whereNull('deleted_at')->find()) {
                throw new BusinessException(422, '第 ' . ($index + 1) . ' 行抽样方案不存在或已停用');
            }
            $lsl = StandardValueValidator::decimal($item['lsl'] ?? null, 'LSL');
            $usl = StandardValueValidator::decimal($item['usl'] ?? null, 'USL');
            $target = StandardValueValidator::decimal($item['target'] ?? null, '目标值');
            StandardValueValidator::assertBounds($lsl, $usl);
            if ($target !== null) {
                if ($lsl !== null && bccomp($target, $lsl, 4) < 0) {
                    throw new BusinessException(422, '第 ' . ($index + 1) . ' 行目标值不能小于 LSL');
                }
                if ($usl !== null && bccomp($target, $usl, 4) > 0) {
                    throw new BusinessException(422, '第 ' . ($index + 1) . ' 行目标值不能大于 USL');
                }
            }
            $judgeType = (int) ($item['judge_type'] ?? 1);
            if (!in_array($judgeType, [1, 2], true)) {
                throw new BusinessException(422, '判定方式只能为计量或计数');
            }
            $unit = trim((string) ($item['unit'] ?? ''));
            if (mb_strlen($unit) > 16) {
                throw new BusinessException(422, '单位不能超过 16 位');
            }

            $details[] = [
                'item_id' => $itemId,
                'seq' => isset($item['seq']) && $item['seq'] !== '' ? max(1, (int) $item['seq']) : $index + 1,
                'lsl' => $lsl,
                'usl' => $usl,
                'target' => $target,
                'unit' => $unit !== '' ? $unit : null,
                'sample_plan_id' => $planId > 0 ? $planId : null,
                'judge_type' => $judgeType,
                'status' => 1,
            ];
        }

        return $details;
    }

    private function normalizeDate(mixed $value): ?string
    {
        $text = trim((string) $value);
        if ($text === '') {
            return null;
        }
        $date = date_create_immutable($text);
        if (!$date || $date->format('Y-m-d') !== $text) {
            throw new BusinessException(422, '生效日期格式必须为 YYYY-MM-DD');
        }

        return $text;
    }

    private function assertTargetExists(int $stdType, int $targetId): void
    {
        $table = self::TARGET_TABLES[$stdType];
        if (!Db::name($table)->where('id', $targetId)->where('status', 1)->whereNull('deleted_at')->find()) {
            throw new BusinessException(422, 'SIP 适用对象不存在或已停用');
        }
    }

    private function findStandard(int $id, bool $lock = false): array
    {
        $query = Db::name('inspection_standard')->where('id', $id)->whereNull('deleted_at');
        if ($lock) {
            $query->lock(true);
        }
        $row = $query->find();
        if (!$row) {
            throw new BusinessException(4004, 'SIP 不存在');
        }

        return $row;
    }

    private function attachStandardMetadata(array &$rows): void
    {
        if ($rows === []) {
            return;
        }
        $targets = [];
        $userIds = [];
        foreach ($rows as $row) {
            $key = (int) $row['std_type'] . ':' . (int) $row['target_id'];
            $targets[$key] = [(int) $row['std_type'], (int) $row['target_id']];
            if (!empty($row['owner_id'])) {
                $userIds[] = (int) $row['owner_id'];
            }
        }
        $targetNames = [];
        foreach (self::TARGET_TABLES as $type => $table) {
            $ids = [];
            foreach ($targets as [$targetType, $targetId]) {
                if ($targetType === $type) {
                    $ids[] = $targetId;
                }
            }
            if ($ids === []) {
                continue;
            }
            $codeField = $table === 'material' ? 'material_code' : ($table === 'product' ? 'product_code' : 'process_code');
            $nameField = $table === 'material' ? 'material_name' : ($table === 'product' ? 'product_name' : 'process_name');
            $records = Db::name($table)->whereIn('id', $ids)->whereNull('deleted_at')
                ->field('id,' . $codeField . ',' . $nameField)->select()->toArray();
            foreach ($records as $record) {
                $targetNames[$type . ':' . (int) $record['id']] = $record[$codeField] . ' ' . $record[$nameField];
            }
        }
        $ownerNames = [];
        if ($userIds !== []) {
            foreach (Db::name('user')->whereIn('id', array_unique($userIds))->whereNull('deleted_at')->field('id,real_name,username')->select()->toArray() as $user) {
                $ownerNames[(int) $user['id']] = $user['real_name'] ?: $user['username'];
            }
        }
        foreach ($rows as &$row) {
            $row['target_name'] = $targetNames[(int) $row['std_type'] . ':' . (int) $row['target_id']] ?? null;
            $row['owner_name'] = $ownerNames[(int) ($row['owner_id'] ?? 0)] ?? null;
        }
    }

    private function attachItemMetadata(array &$rows): void
    {
        if ($rows === []) {
            return;
        }
        $itemIds = array_values(array_unique(array_map(static fn (array $row): int => (int) $row['item_id'], $rows)));
        $planIds = array_values(array_unique(array_filter(array_map(static fn (array $row): int => (int) ($row['sample_plan_id'] ?? 0), $rows))));
        $itemMap = [];
        if ($itemIds !== []) {
            foreach (Db::name('inspection_item')->whereIn('id', $itemIds)->field('id,item_code,item_name,category,unit,method,standard_desc')->select()->toArray() as $item) {
                $itemMap[(int) $item['id']] = $item;
            }
        }
        $planMap = [];
        if ($planIds !== []) {
            foreach (Db::name('sampling_plan')->whereIn('id', $planIds)->field('id,plan_code,plan_name,aql,lot_min,lot_max,sample_size,ac,re')->select()->toArray() as $plan) {
                $planMap[(int) $plan['id']] = $plan;
            }
        }
        foreach ($rows as &$row) {
            $item = $itemMap[(int) $row['item_id']] ?? [];
            $plan = $planMap[(int) ($row['sample_plan_id'] ?? 0)] ?? [];
            $row['item_code'] = $item['item_code'] ?? null;
            $row['item_name'] = $item['item_name'] ?? null;
            $row['category'] = $item['category'] ?? null;
            $row['method'] = $item['method'] ?? null;
            $row['standard_desc'] = $item['standard_desc'] ?? null;
            $row['sample_plan_code'] = $plan['plan_code'] ?? null;
            $row['sample_plan_name'] = $plan['plan_name'] ?? null;
            $row['aql'] = $plan['aql'] ?? null;
            $row['sample_size'] = $plan['sample_size'] ?? null;
            $row['ac'] = $plan['ac'] ?? null;
            $row['re'] = $plan['re'] ?? null;
        }
    }
}
