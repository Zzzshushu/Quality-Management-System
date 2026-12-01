<?php

namespace app\service;

use app\exception\BusinessException;
use DateTimeImmutable;
use think\facade\Db;

class IpqcService
{
    private const ORDER_TYPES = ['FAI', 'PATROL'];
    private const TYPE_NAMES = ['FAI' => '首件确认', 'PATROL' => '过程巡检'];

    public function orders(array $filters, int $page, int $pageSize): array
    {
        $query = Db::name('inspection_order')
            ->whereIn('inspection_type', self::ORDER_TYPES)
            ->whereNull('deleted_at');
        if (!empty($filters['id'])) {
            $query->where('id', (int) $filters['id']);
        }
        if (!empty($filters['inspection_type'])) {
            $type = strtoupper(trim((string) $filters['inspection_type']));
            $query->where('inspection_type', in_array($type, self::ORDER_TYPES, true) ? $type : '__invalid__');
        }
        foreach (['product_id', 'process_id', 'status', 'result'] as $field) {
            if (isset($filters[$field]) && $filters[$field] !== '') {
                $query->where($field, (int) $filters[$field]);
            }
        }
        $workshop = trim((string) ($filters['workshop'] ?? ''));
        if ($workshop !== '') {
            $query->where('workshop', $workshop);
        }
        foreach (['date_from' => '>=', 'date_to' => '<='] as $field => $operator) {
            $value = trim((string) ($filters[$field] ?? ''));
            if ($value !== '') {
                $query->where('inspect_date', $operator, $this->requiredDate($value, '检验日期'));
            }
        }
        $keyword = trim((string) ($filters['keyword'] ?? ''));
        if ($keyword !== '') {
            $query->where(function ($q) use ($keyword): void {
                $q->whereLike('order_no', '%' . $keyword . '%')
                    ->whereOr('work_order_no', 'like', '%' . $keyword . '%')
                    ->whereOr('workshop', 'like', '%' . $keyword . '%');
            });
        }

        $total = (clone $query)->count();
        $rows = $query->order('id', 'desc')->page($page, $pageSize)->select()->toArray();
        $this->attachOrderMetadata($rows);

        return [$rows, $total];
    }

    public function orderDetail(int $id): array
    {
        [$rows] = $this->orders(['id' => $id], 1, 1);
        if ($rows === []) {
            throw new BusinessException(4004, 'IPQC 检验单不存在');
        }

        return $rows[0];
    }

    public function saveInspection(array $data, string $type, int $operatorId): array
    {
        if (!in_array($type, self::ORDER_TYPES, true)) {
            throw new BusinessException(422, '巡检类型不正确');
        }
        $id = (int) ($data['id'] ?? 0);
        $existing = $id > 0 ? $this->findOrder($id) : null;
        if ($existing && (string) $existing['inspection_type'] !== $type) {
            throw new BusinessException(422, '检验单类型与保存接口不一致');
        }
        if ($existing && !in_array((int) $existing['status'], [1, 2], true)) {
            throw new BusinessException(4009, '已完成或关闭的检验单不能编辑');
        }

        $workOrderNo = $this->requiredText($data['work_order_no'] ?? null, '工单号', 64);
        if (!preg_match('/^[A-Za-z0-9_.-]+$/', $workOrderNo)) {
            throw new BusinessException(422, '工单号只能包含字母、数字、点、横线和下划线');
        }
        $productId = (int) ($data['product_id'] ?? 0);
        $product = $this->activeMaster('product', $productId, '产品');
        $processId = (int) ($data['process_id'] ?? 0);
        $process = $processId > 0 ? $this->activeMaster('process', $processId, '工序') : null;
        $workshop = $this->nullableText($data['workshop'] ?? null, '车间/产线', 64)
            ?: (string) ($process['workshop'] ?? '');
        if ($workshop === '') {
            throw new BusinessException(422, '车间/产线不能为空');
        }
        $orderQty = IqcJudgeCalculator::decimalQuantity($data['order_qty'] ?? null, '生产/送检数量');
        $inspectDate = $this->requiredDate(
            trim((string) ($data['inspect_date'] ?? '')) ?: date('Y-m-d'),
            '检验日期'
        );
        $inspectorId = (int) ($data['inspector_id'] ?? 0) ?: $operatorId;
        if (!Db::name('user')->where('id', $inspectorId)->where('status', 1)->whereNull('deleted_at')->find()) {
            throw new BusinessException(422, '检验员不存在或已停用');
        }
        $standardId = (int) ($data['standard_id'] ?? 0);
        $sip = $this->findEffectiveSip($productId, $processId, $inspectDate, $type, $standardId);
        [$resultRows, $defaultSampleQty] = $this->prepareSipRows($sip, $orderQty);

        $rawResults = $data['results'] ?? [];
        if (is_string($rawResults)) {
            $rawResults = json_decode($rawResults, true);
        }
        if (!is_array($rawResults)) {
            throw new BusinessException(422, '检验结果格式不正确');
        }
        [$sampleQty, $result] = $this->evaluateResultRows(
            $resultRows,
            $rawResults,
            $orderQty,
            $defaultSampleQty,
            $operatorId
        );

        $orderNo = $existing ? (string) $existing['order_no'] : trim((string) ($data['order_no'] ?? ''));
        if ($orderNo === '') {
            $orderNo = (new CodeRuleService())->next('IPQC');
        }
        if (!preg_match('/^[A-Za-z0-9_-]{2,64}$/', $orderNo)) {
            throw new BusinessException(422, '检验单号只能包含字母、数字、横线和下划线');
        }
        $duplicate = Db::name('inspection_order')->where('order_no', $orderNo)->whereNull('deleted_at');
        if ($id > 0) {
            $duplicate->where('id', '<>', $id);
        }
        if ($duplicate->find()) {
            throw new BusinessException(422, '检验单号已存在');
        }

        $fields = [
            'order_no' => $orderNo,
            'inspection_type' => $type,
            'work_order_no' => $workOrderNo,
            'ref_type' => 'work_order',
            'product_id' => $productId,
            'material_id' => null,
            'lot_id' => null,
            'process_id' => $processId > 0 ? $processId : null,
            'workshop' => $workshop,
            'order_qty' => $orderQty,
            'sample_qty' => $sampleQty,
            'inspector_id' => $inspectorId,
            'inspect_date' => $inspectDate,
            'status' => $rawResults === [] ? 1 : 3,
            'result' => $result,
            'remark' => $this->nullableText($data['remark'] ?? null, '备注', 255),
            'updated_by' => $operatorId,
        ];

        $savedId = Db::transaction(function () use ($id, $fields, $resultRows, $operatorId): int {
            if ($id > 0) {
                Db::name('inspection_order')->where('id', $id)->update($fields);
            } else {
                $fields['created_by'] = $operatorId;
                $id = (int) Db::name('inspection_order')->insertGetId($fields);
            }
            $now = date('Y-m-d H:i:s');
            Db::name('inspection_result')->where('order_id', $id)->whereNull('deleted_at')->update([
                'deleted_at' => $now,
                'updated_by' => $operatorId,
            ]);
            Db::name('defect_record')->where('order_id', $id)->whereNull('deleted_at')->update([
                'status' => 0,
                'deleted_at' => $now,
                'updated_by' => $operatorId,
            ]);
            foreach ($resultRows as $row) {
                unset($row['id']);
                $defectDesc = (string) ($row['defect_desc'] ?? '');
                unset($row['defect_desc']);
                $row['order_id'] = $id;
                $row['created_by'] = $operatorId;
                $row['updated_by'] = $operatorId;
                Db::name('inspection_result')->insert($row);
                if ((int) ($row['judge'] ?? 0) === 2) {
                    Db::name('defect_record')->insert([
                        'order_id' => $id,
                        'defect_qty' => bccomp((string) $row['qty_defect'], '0', 4) > 0 ? $row['qty_defect'] : '1',
                        'defect_desc' => $defectDesc,
                        'severity' => 1,
                        'handler_id' => $operatorId,
                        'status' => 1,
                        'created_by' => $operatorId,
                        'updated_by' => $operatorId,
                    ]);
                }
            }

            return $id;
        });

        return $this->orderDetail($savedId);
    }

    public function lineStops(array $filters, int $page, int $pageSize): array
    {
        $query = Db::name('line_stop')->whereNull('deleted_at');
        if (!empty($filters['id'])) {
            $query->where('id', (int) $filters['id']);
        }
        foreach (['product_id', 'process_id', 'status', 'approve_status'] as $field) {
            if (isset($filters[$field]) && $filters[$field] !== '') {
                $query->where($field, (int) $filters[$field]);
            }
        }
        $keyword = trim((string) ($filters['keyword'] ?? ''));
        if ($keyword !== '') {
            $query->where(function ($q) use ($keyword): void {
                $q->whereLike('stop_no', '%' . $keyword . '%')
                    ->whereOr('workshop', 'like', '%' . $keyword . '%')
                    ->whereOr('reason', 'like', '%' . $keyword . '%');
            });
        }

        $total = (clone $query)->count();
        $rows = $query->order('id', 'desc')->page($page, $pageSize)->select()->toArray();
        $this->attachLineStopMetadata($rows);

        return [$rows, $total];
    }

    public function saveLineStop(array $data, int $operatorId): array
    {
        $workshop = $this->requiredText($data['workshop'] ?? null, '车间/产线', 64);
        $reason = $this->requiredText($data['reason'] ?? null, '停线原因', 255);
        $productId = (int) ($data['product_id'] ?? 0);
        if ($productId > 0) {
            $this->activeMaster('product', $productId, '产品');
        }
        $processId = (int) ($data['process_id'] ?? 0);
        if ($processId > 0) {
            $this->activeMaster('process', $processId, '工序');
        }
        $startTime = $this->dateTime($data['start_time'] ?? null, '停线时间') ?: date('Y-m-d H:i:s');
        $id = (int) Db::name('line_stop')->insertGetId([
            'stop_no' => (new CodeRuleService())->next('STOP'),
            'workshop' => $workshop,
            'process_id' => $processId > 0 ? $processId : null,
            'product_id' => $productId > 0 ? $productId : null,
            'reason' => $reason,
            'start_time' => $startTime,
            'duration_min' => 0,
            'initiator_id' => $operatorId,
            'approve_status' => 1,
            'handle_measure' => $this->nullableText($data['handle_measure'] ?? null, '处理措施', 500),
            'status' => 1,
            'created_by' => $operatorId,
            'updated_by' => $operatorId,
        ]);

        return $this->lineStopDetail($id);
    }

    public function approveLineStop(array $data, int $operatorId): array
    {
        $id = (int) ($data['id'] ?? 0);
        $record = $this->findLineStop($id);
        if ((int) $record['approve_status'] !== 1 || (int) $record['status'] !== 1) {
            throw new BusinessException(4009, '当前停线单不能重复审批');
        }
        $decision = (int) ($data['approve_status'] ?? 0);
        $updates = LineStopState::approvalUpdates($decision, $record['start_time'] ?? null, date('Y-m-d H:i:s'));
        $handleMeasure = $this->nullableText($data['handle_measure'] ?? null, '处理措施', 500);
        if ($handleMeasure !== null) {
            $updates['handle_measure'] = $handleMeasure;
        }
        $updates['updated_by'] = $operatorId;
        $changed = Db::name('line_stop')->where('id', $id)->whereNull('deleted_at')
            ->where('approve_status', 1)->where('status', 1)->update($updates);
        if ($changed !== 1) {
            throw new BusinessException(4009, '停线单已被处理，请刷新后重试');
        }

        return $this->lineStopDetail($id);
    }

    public function resumeLineStop(array $data, int $operatorId): array
    {
        $id = (int) ($data['id'] ?? 0);
        $record = $this->findLineStop($id);
        if (!LineStopState::canResume($record)) {
            throw new BusinessException(4009, '只有审批通过且停线中的记录可以恢复生产');
        }
        $resumeTime = $this->dateTime($data['resume_time'] ?? null, '恢复时间') ?: date('Y-m-d H:i:s');
        $changed = Db::name('line_stop')->where('id', $id)->whereNull('deleted_at')
            ->where('approve_status', (int) $record['approve_status'])
            ->where('status', (int) $record['status'])->update([
            'resume_time' => $resumeTime,
            'duration_min' => LineStopState::durationMinutes($record['start_time'] ?? null, $resumeTime),
            'status' => 2,
            'updated_by' => $operatorId,
        ]);
        if ($changed !== 1) {
            throw new BusinessException(4009, '停线单已被处理，请刷新后重试');
        }

        return $this->lineStopDetail($id);
    }

    private function evaluateResultRows(
        array &$rows,
        array $rawResults,
        string $orderQty,
        string $defaultSampleQty,
        int $operatorId
    ): array {
        if ($rawResults === []) {
            return [$defaultSampleQty, null];
        }
        $rawByItem = [];
        foreach ($rawResults as $raw) {
            if (!is_array($raw)) {
                throw new BusinessException(422, '检验结果格式不正确');
            }
            $standardItemId = (int) ($raw['standard_item_id'] ?? 0);
            if ($standardItemId <= 0 || isset($rawByItem[$standardItemId])) {
                throw new BusinessException(422, '检验结果中的 SIP 明细 ID 不正确或重复');
            }
            $rawByItem[$standardItemId] = $raw;
        }
        $standardIds = array_map(static fn (array $row): int => (int) $row['standard_item_id'], $rows);
        if (count($rawByItem) !== count($standardIds)) {
            throw new BusinessException(422, '全部 SIP 明细都必须录入检验结果');
        }
        $standardMap = array_column(
            Db::name('standard_item')->whereIn('id', $standardIds)->whereNull('deleted_at')->select()->toArray(),
            null,
            'id'
        );
        $planIds = array_values(array_unique(array_filter(array_map(
            static fn (array $row): int => (int) ($row['sample_plan_id'] ?? 0),
            $standardMap
        ))));
        $planMap = $planIds === [] ? [] : array_column(
            Db::name('sampling_plan')->whereIn('id', $planIds)->whereNull('deleted_at')->select()->toArray(),
            null,
            'id'
        );
        $itemIds = array_values(array_unique(array_filter(array_map(
            static fn (array $row): int => (int) ($row['item_id'] ?? 0),
            $standardMap
        ))));
        $itemMap = $itemIds === [] ? [] : array_column(
            Db::name('inspection_item')->whereIn('id', $itemIds)->whereNull('deleted_at')
                ->field('id,item_code,item_name')->select()->toArray(),
            null,
            'id'
        );
        $sampleQty = '0';
        $judges = [];
        foreach ($rows as &$row) {
            $standardItemId = (int) $row['standard_item_id'];
            if (!isset($rawByItem[$standardItemId]) || !isset($standardMap[$standardItemId])) {
                throw new BusinessException(422, '检验结果与 SIP 明细不一致');
            }
            $standardItem = $standardMap[$standardItemId];
            $planId = (int) ($standardItem['sample_plan_id'] ?? 0);
            $plan = $planId > 0 ? ($planMap[$planId] ?? null) : null;
            $raw = $rawByItem[$standardItemId];
            $inspected = IqcJudgeCalculator::decimalQuantity($raw['qty_inspected'] ?? $row['qty_inspected'], '检验数量');
            if (bccomp($inspected, $orderQty, 4) > 0) {
                throw new BusinessException(422, '检验数量不能大于生产/送检数量');
            }
            if (bccomp($inspected, (string) $row['qty_inspected'], 4) !== 0) {
                throw new BusinessException(422, '检验数量必须等于 SIP 抽样方案样本量');
            }
            $defectQty = IqcJudgeCalculator::defectQuantity($raw['qty_defect'] ?? 0, '不良数量', $inspected);
            $measured = $raw['measured_value'] ?? null;
            $judge = IqcJudgeCalculator::judgeItem(
                $standardItem,
                ['measured_value' => $measured, 'qty_inspected' => $inspected, 'qty_defect' => $defectQty],
                $plan
            );
            $judges[] = $judge;
            if (bccomp($inspected, $sampleQty, 4) > 0) {
                $sampleQty = $inspected;
            }
            $item = $itemMap[(int) ($standardItem['item_id'] ?? 0)] ?? [];
            $remark = $this->nullableText($raw['remark'] ?? null, '检验明细备注', 255);
            $row['measured_value'] = $measured === null || $measured === '' ? null : trim((string) $measured);
            $row['qty_inspected'] = $inspected;
            $row['qty_defect'] = $defectQty;
            $row['judge'] = $judge;
            $row['remark'] = $remark;
            $row['defect_desc'] = (string) ($item['item_name'] ?? ('SIP明细#' . $standardItemId))
                . ($remark !== null ? '：' . $remark : '');
        }

        return [$sampleQty, IqcJudgeCalculator::judgeOrder($judges)];
    }

    private function findEffectiveSip(
        int $productId,
        int $processId,
        string $inspectDate,
        string $type,
        int $standardId
    ): array {
        if ($standardId > 0) {
            $sip = Db::name('inspection_standard')->where('id', $standardId)->where('status', 2)
                ->whereNull('deleted_at')->find();
            if (!$sip) {
                throw new BusinessException(422, '指定 SIP 不存在或未生效');
            }
            $matches = ((int) $sip['std_type'] === 2 && (int) $sip['target_id'] === $productId)
                || ((int) $sip['std_type'] === 3 && $processId > 0 && (int) $sip['target_id'] === $processId);
            if (!$matches) {
                throw new BusinessException(422, '指定 SIP 与产品/工序不匹配');
            }
            return $sip;
        }

        $targets = $type === 'FAI' ? [[2, $productId], [3, $processId]] : [[3, $processId], [2, $productId]];
        foreach ($targets as [$stdType, $targetId]) {
            if ($targetId <= 0) {
                continue;
            }
            $sip = Db::name('inspection_standard')
                ->where('std_type', $stdType)->where('target_id', $targetId)->where('status', 2)
                ->where(function ($q) use ($inspectDate): void {
                    $q->whereNull('effective_date')->whereOr('effective_date', '<=', $inspectDate);
                })
                ->whereNull('deleted_at')->order('effective_date', 'desc')->order('id', 'desc')->find();
            if ($sip) {
                return $sip;
            }
        }

        throw new BusinessException(4009, '产品/工序没有当前生效的 SIP');
    }

    private function prepareSipRows(array $sip, string $orderQty): array
    {
        $rows = Db::name('standard_item')->where('standard_id', (int) $sip['id'])->where('status', 1)
            ->whereNull('deleted_at')->order('seq')->order('id')->select()->toArray();
        if ($rows === []) {
            throw new BusinessException(4009, '生效 SIP 没有可用检验明细');
        }
        $planIds = array_values(array_unique(array_filter(array_map(
            static fn (array $row): int => (int) ($row['sample_plan_id'] ?? 0),
            $rows
        ))));
        $planMap = $planIds === [] ? [] : array_column(
            Db::name('sampling_plan')->whereIn('id', $planIds)->whereNull('deleted_at')->select()->toArray(),
            null,
            'id'
        );
        $sampleQty = '0';
        $result = [];
        foreach ($rows as $row) {
            $planId = (int) ($row['sample_plan_id'] ?? 0);
            $sampleSize = $orderQty;
            if ($planId > 0) {
                $plan = $planMap[$planId] ?? null;
                if (!$plan) {
                    throw new BusinessException(4009, 'SIP 明细引用的抽样方案不存在');
                }
                if (
                    bccomp($orderQty, (string) (int) $plan['lot_min'], 4) < 0
                    || ((int) $plan['lot_max'] > 0 && bccomp($orderQty, (string) (int) $plan['lot_max'], 4) > 0)
                ) {
                    throw new BusinessException(4009, '抽样方案不适用于当前生产批量');
                }
                if ((int) $plan['sample_size'] > 0 && bccomp((string) (int) $plan['sample_size'], $orderQty, 4) < 0) {
                    $sampleSize = (string) (int) $plan['sample_size'];
                }
            }
            if (bccomp($sampleSize, $sampleQty, 4) > 0) {
                $sampleQty = $sampleSize;
            }
            $result[] = [
                'standard_item_id' => (int) $row['id'],
                'item_id' => (int) $row['item_id'],
                'sample_no' => null,
                'measured_value' => null,
                'qty_inspected' => $sampleSize,
                'qty_defect' => '0',
                'judge' => null,
                'remark' => null,
            ];
        }

        return [$result, $sampleQty];
    }

    private function attachOrderMetadata(array &$rows): void
    {
        if ($rows === []) {
            return;
        }
        $orderIds = array_map(static fn (array $row): int => (int) $row['id'], $rows);
        $productIds = array_values(array_unique(array_filter(array_map(
            static fn (array $row): int => (int) ($row['product_id'] ?? 0),
            $rows
        ))));
        $processIds = array_values(array_unique(array_filter(array_map(
            static fn (array $row): int => (int) ($row['process_id'] ?? 0),
            $rows
        ))));
        $userIds = array_values(array_unique(array_filter(array_map(
            static fn (array $row): int => (int) ($row['inspector_id'] ?? 0),
            $rows
        ))));
        $productMap = $productIds === [] ? [] : array_column(
            Db::name('product')->whereIn('id', $productIds)->field('id,product_code,product_name,unit')->select()->toArray(),
            null,
            'id'
        );
        $processMap = $processIds === [] ? [] : array_column(
            Db::name('process')->whereIn('id', $processIds)->field('id,process_code,process_name')->select()->toArray(),
            null,
            'id'
        );
        $userMap = $userIds === [] ? [] : array_column(
            Db::name('user')->whereIn('id', $userIds)->field('id,real_name,username')->select()->toArray(),
            null,
            'id'
        );
        $results = Db::name('inspection_result')->whereIn('order_id', $orderIds)->whereNull('deleted_at')
            ->order('id')->select()->toArray();
        $standardIds = array_values(array_unique(array_filter(array_map(
            static fn (array $row): int => (int) ($row['standard_item_id'] ?? 0),
            $results
        ))));
        $itemIds = array_values(array_unique(array_filter(array_map(
            static fn (array $row): int => (int) ($row['item_id'] ?? 0),
            $results
        ))));
        $standardMap = $standardIds === [] ? [] : array_column(
            Db::name('standard_item')->whereIn('id', $standardIds)->select()->toArray(),
            null,
            'id'
        );
        $itemMap = $itemIds === [] ? [] : array_column(
            Db::name('inspection_item')->whereIn('id', $itemIds)->field('id,item_code,item_name,unit')->select()->toArray(),
            null,
            'id'
        );
        $planIds = array_values(array_unique(array_filter(array_map(
            static fn (array $row): int => (int) ($row['sample_plan_id'] ?? 0),
            $standardMap
        ))));
        $planMap = $planIds === [] ? [] : array_column(
            Db::name('sampling_plan')->whereIn('id', $planIds)->select()->toArray(),
            null,
            'id'
        );
        $resultMap = [];
        foreach ($results as $result) {
            $standard = $standardMap[(int) ($result['standard_item_id'] ?? 0)] ?? [];
            $item = $itemMap[(int) ($result['item_id'] ?? 0)] ?? [];
            $plan = $planMap[(int) ($standard['sample_plan_id'] ?? 0)] ?? [];
            $result['item_code'] = $item['item_code'] ?? null;
            $result['item_name'] = $item['item_name'] ?? null;
            $result['item_unit'] = $item['unit'] ?? ($standard['unit'] ?? null);
            $result['lsl'] = $standard['lsl'] ?? null;
            $result['usl'] = $standard['usl'] ?? null;
            $result['target'] = $standard['target'] ?? null;
            $result['judge_type'] = isset($standard['judge_type']) ? (int) $standard['judge_type'] : null;
            $result['sample_plan_code'] = $plan['plan_code'] ?? null;
            $result['ac'] = isset($plan['ac']) ? (int) $plan['ac'] : null;
            $result['re'] = isset($plan['re']) ? (int) $plan['re'] : null;
            $resultMap[(int) $result['order_id']][] = $result;
        }
        $defectMap = [];
        foreach (Db::name('defect_record')->whereIn('order_id', $orderIds)->whereNull('deleted_at')->select()->toArray() as $defect) {
            $defectMap[(int) $defect['order_id']][] = $defect;
        }
        foreach ($rows as &$row) {
            $product = $productMap[(int) ($row['product_id'] ?? 0)] ?? [];
            $process = $processMap[(int) ($row['process_id'] ?? 0)] ?? [];
            $user = $userMap[(int) ($row['inspector_id'] ?? 0)] ?? [];
            $row['type_name'] = self::TYPE_NAMES[(string) $row['inspection_type']] ?? null;
            $row['product_code'] = $product['product_code'] ?? null;
            $row['product_name'] = $product['product_name'] ?? null;
            $row['unit'] = $product['unit'] ?? null;
            $row['process_code'] = $process['process_code'] ?? null;
            $row['process_name'] = $process['process_name'] ?? null;
            $row['inspector_name'] = $user['real_name'] ?? ($user['username'] ?? null);
            $row['results'] = $resultMap[(int) $row['id']] ?? [];
            $row['defects'] = $defectMap[(int) $row['id']] ?? [];
        }
    }

    private function attachLineStopMetadata(array &$rows): void
    {
        if ($rows === []) {
            return;
        }
        $productIds = array_values(array_unique(array_filter(array_map(
            static fn (array $row): int => (int) ($row['product_id'] ?? 0),
            $rows
        ))));
        $processIds = array_values(array_unique(array_filter(array_map(
            static fn (array $row): int => (int) ($row['process_id'] ?? 0),
            $rows
        ))));
        $userIds = array_values(array_unique(array_filter(array_map(
            static fn (array $row): int => (int) ($row['initiator_id'] ?? 0),
            $rows
        ))));
        $productMap = $productIds === [] ? [] : array_column(
            Db::name('product')->whereIn('id', $productIds)->field('id,product_code,product_name')->select()->toArray(),
            null,
            'id'
        );
        $processMap = $processIds === [] ? [] : array_column(
            Db::name('process')->whereIn('id', $processIds)->field('id,process_code,process_name')->select()->toArray(),
            null,
            'id'
        );
        $userMap = $userIds === [] ? [] : array_column(
            Db::name('user')->whereIn('id', $userIds)->field('id,real_name,username')->select()->toArray(),
            null,
            'id'
        );
        foreach ($rows as &$row) {
            $product = $productMap[(int) ($row['product_id'] ?? 0)] ?? [];
            $process = $processMap[(int) ($row['process_id'] ?? 0)] ?? [];
            $user = $userMap[(int) ($row['initiator_id'] ?? 0)] ?? [];
            $row['product_code'] = $product['product_code'] ?? null;
            $row['product_name'] = $product['product_name'] ?? null;
            $row['process_code'] = $process['process_code'] ?? null;
            $row['process_name'] = $process['process_name'] ?? null;
            $row['initiator_name'] = $user['real_name'] ?? ($user['username'] ?? null);
        }
    }

    private function findOrder(int $id): array
    {
        if ($id <= 0) {
            throw new BusinessException(422, '检验单 ID 不能为空');
        }
        $row = Db::name('inspection_order')->where('id', $id)->whereIn('inspection_type', self::ORDER_TYPES)
            ->whereNull('deleted_at')->find();
        if (!$row) {
            throw new BusinessException(4004, 'IPQC 检验单不存在');
        }

        return $row;
    }

    private function findLineStop(int $id): array
    {
        if ($id <= 0) {
            throw new BusinessException(422, '停线单 ID 不能为空');
        }
        $row = Db::name('line_stop')->where('id', $id)->whereNull('deleted_at')->find();
        if (!$row) {
            throw new BusinessException(4004, '停线单不存在');
        }

        return $row;
    }

    private function lineStopDetail(int $id): array
    {
        [$rows] = $this->lineStops(['id' => $id], 1, 1);
        if ($rows === []) {
            throw new BusinessException(4004, '停线单不存在');
        }

        return $rows[0];
    }

    private function activeMaster(string $table, int $id, string $label): array
    {
        if ($id <= 0) {
            throw new BusinessException(422, $label . '不能为空');
        }
        $row = Db::name($table)->where('id', $id)->where('status', 1)->whereNull('deleted_at')->find();
        if (!$row) {
            throw new BusinessException(422, $label . '不存在或已停用');
        }

        return $row;
    }

    private function requiredText(mixed $value, string $label, int $maxLength): string
    {
        $text = trim((string) $value);
        if ($text === '' || mb_strlen($text) > $maxLength) {
            throw new BusinessException(422, $label . '不能为空且不能超过 ' . $maxLength . ' 位');
        }

        return $text;
    }

    private function nullableText(mixed $value, string $label, int $maxLength): ?string
    {
        $text = trim((string) ($value ?? ''));
        if ($text === '') {
            return null;
        }
        if (mb_strlen($text) > $maxLength) {
            throw new BusinessException(422, $label . '不能超过 ' . $maxLength . ' 位');
        }

        return $text;
    }

    private function requiredDate(string $value, string $label): string
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if (!$date || $date->format('Y-m-d') !== $value) {
            throw new BusinessException(422, $label . '格式必须为 YYYY-MM-DD');
        }

        return $value;
    }

    private function dateTime(mixed $value, string $label): ?string
    {
        $text = trim((string) ($value ?? ''));
        if ($text === '') {
            return null;
        }
        $text = str_replace('T', ' ', $text);
        if (strlen($text) === 16) {
            $text .= ':00';
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $text);
        if (!$date || $date->format('Y-m-d H:i:s') !== $text) {
            throw new BusinessException(422, $label . '格式必须为 YYYY-MM-DD HH:mm:ss');
        }

        return $text;
    }
}
