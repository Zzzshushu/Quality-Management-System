<?php

namespace app\service;

use app\exception\BusinessException;
use DateTimeImmutable;
use think\facade\Db;

class FqcOqcService
{
    private const ORDER_TYPES = ['FQC', 'OQC'];
    private const TYPE_NAMES = ['FQC' => '成品最终检验', 'OQC' => '出货检验'];

    public function orders(array $filters, int $page, int $pageSize, string $type): array
    {
        $type = $this->normalizeType($type);
        $query = Db::name('inspection_order')
            ->where('inspection_type', $type)
            ->whereNull('deleted_at');
        if (!empty($filters['id'])) {
            $query->where('id', (int) $filters['id']);
        }
        foreach (['product_id', 'process_id', 'status', 'result'] as $field) {
            if (isset($filters[$field]) && $filters[$field] !== '') {
                $query->where($field, (int) $filters[$field]);
            }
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

    public function orderDetail(int $id, string $type): array
    {
        [$rows] = $this->orders(['id' => $id], 1, 1, $type);
        if ($rows === []) {
            throw new BusinessException(4004, $type . ' 检验单不存在');
        }

        return $rows[0];
    }

    public function judgeFqc(array $data, int $operatorId): array
    {
        $orderId = (int) ($data['order_id'] ?? $data['id'] ?? 0);
        $existing = $orderId > 0 ? $this->findOrder($orderId, 'FQC') : null;

        if ($existing !== null) {
            if (!FqcOqcState::canJudge((int) $existing['status'])) {
                throw new BusinessException(4009, '当前 FQC 检验单状态不能重复判定');
            }
            $orderQty = (string) $existing['order_qty'];
            $sip = $this->findSipForExistingOrder($existing, 'FQC');
            $resultRows = Db::name('inspection_result')->where('order_id', $orderId)
                ->whereNull('deleted_at')->order('id')->select()->toArray();
            if ($resultRows === []) {
                throw new BusinessException(4009, 'FQC 检验单没有待录入结果');
            }
        } else {
            $context = $this->normalizeFqcCreate($data, $operatorId);
            $orderQty = $context['order_qty'];
            $sip = $context['sip'];
            [$resultRows] = $this->prepareSipRows($sip, $orderQty);
        }

        [$updates, $defects, $sampleQty, $result] = $this->evaluateResultRows(
            $resultRows,
            $data['results'] ?? [],
            $orderQty,
            (string) ($existing['sample_qty'] ?? '0'),
            $operatorId
        );

        $oqcRows = [];
        $oqcSampleQty = '0';
        if (FqcOqcState::createsOqc($result)) {
            [$oqcRows, $oqcSampleQty] = $this->prepareSipRows($sip, $orderQty);
        }

        $saved = Db::transaction(function () use (
            $existing,
            $orderId,
            $data,
            $operatorId,
            $updates,
            $defects,
            $sampleQty,
            $result,
            $oqcRows,
            $oqcSampleQty
        ): array {
            if ($existing === null) {
                $context = $this->normalizeFqcCreate($data, $operatorId);
                $orderId = (int) Db::name('inspection_order')->insertGetId([
                    'order_no' => (new CodeRuleService())->next('FQC'),
                    'inspection_type' => 'FQC',
                    'ref_type' => 'work_order',
                    'ref_id' => null,
                    'product_id' => $context['product_id'],
                    'process_id' => $context['process_id'],
                    'workshop' => $context['workshop'],
                    'work_order_no' => $context['work_order_no'],
                    'order_qty' => $context['order_qty'],
                    'sample_qty' => $sampleQty,
                    'inspector_id' => $context['inspector_id'],
                    'inspect_date' => $context['inspect_date'],
                    'status' => 3,
                    'result' => $result,
                    'remark' => $context['remark'],
                    'created_by' => $operatorId,
                    'updated_by' => $operatorId,
                ]);
                foreach ($updates as $row) {
                    unset($row['id']);
                    $row['order_id'] = $orderId;
                    $row['created_by'] = $operatorId;
                    $row['updated_by'] = $operatorId;
                    Db::name('inspection_result')->insert($row);
                }
            } else {
                foreach ($updates as $row) {
                    $resultId = (int) $row['id'];
                    unset($row['id']);
                    Db::name('inspection_result')->where('id', $resultId)->update($row);
                }
                Db::name('inspection_order')->where('id', $orderId)->update([
                    'sample_qty' => $sampleQty,
                    'status' => 3,
                    'result' => $result,
                    'remark' => $this->nullableText($data['remark'] ?? $existing['remark'] ?? null, '检验单备注', 255),
                    'updated_by' => $operatorId,
                ]);
            }

            $this->refreshDefects($orderId, $defects, $operatorId);
            $order = $this->findOrder($orderId, 'FQC');
            $ncrNo = null;
            if (FqcOqcState::requiresNcr($result)) {
                $ncrNo = $this->createNcrIfMissing($order, 'FQC', $defects, $operatorId);
            }

            $oqcOrderNo = null;
            if (FqcOqcState::createsOqc($result)) {
                $oqcOrderNo = $this->insertOqcIfMissing($order, $oqcRows, $oqcSampleQty, $operatorId);
            }

            return ['order_id' => $orderId, 'ncr_no' => $ncrNo, 'oqc_order_no' => $oqcOrderNo];
        });

        $detail = $this->orderDetail((int) $saved['order_id'], 'FQC');
        $detail['ncr_no'] = $detail['ncr_no'] ?? $saved['ncr_no'];
        $detail['oqc_order_no'] = $detail['oqc_order_no'] ?? $saved['oqc_order_no'];
        $detail['released'] = false;
        $detail['next_action'] = FqcOqcState::requiresNcr($result)
            ? 'REWORK_OR_NCR'
            : 'OQC_PENDING';

        return $detail;
    }

    public function judgeOqc(array $data, int $operatorId): array
    {
        $orderId = (int) ($data['order_id'] ?? $data['id'] ?? 0);
        if ($orderId <= 0) {
            throw new BusinessException(422, 'OQC 检验单 ID 不能为空');
        }
        $order = $this->findOrder($orderId, 'OQC');
        if (!FqcOqcState::canJudge((int) $order['status'])) {
            throw new BusinessException(4009, '当前 OQC 检验单状态不能重复判定');
        }
        $this->assertFqcReleased($order);

        $resultRows = Db::name('inspection_result')->where('order_id', $orderId)
            ->whereNull('deleted_at')->order('id')->select()->toArray();
        if ($resultRows === []) {
            throw new BusinessException(4009, 'OQC 检验单没有待录入结果');
        }
        [$updates, $defects, $sampleQty, $result] = $this->evaluateResultRows(
            $resultRows,
            $data['results'] ?? [],
            (string) $order['order_qty'],
            (string) $order['sample_qty'],
            $operatorId
        );

        $saved = Db::transaction(function () use (
            $order,
            $orderId,
            $data,
            $operatorId,
            $updates,
            $defects,
            $sampleQty,
            $result
        ): array {
            foreach ($updates as $row) {
                $resultId = (int) $row['id'];
                unset($row['id']);
                Db::name('inspection_result')->where('id', $resultId)->update($row);
            }
            $this->refreshDefects($orderId, $defects, $operatorId);
            Db::name('inspection_order')->where('id', $orderId)->update([
                'sample_qty' => $sampleQty,
                'status' => 3,
                'result' => $result,
                'remark' => $this->nullableText($data['remark'] ?? $order['remark'] ?? null, '检验单备注', 255),
                'updated_by' => $operatorId,
            ]);
            $ncrNo = null;
            if (FqcOqcState::requiresNcr($result)) {
                $ncrNo = $this->createNcrIfMissing($order, 'OQC', $defects, $operatorId);
            }

            return ['ncr_no' => $ncrNo];
        });

        $detail = $this->orderDetail($orderId, 'OQC');
        $detail['ncr_no'] = $detail['ncr_no'] ?? $saved['ncr_no'];
        $detail['released'] = FqcOqcState::isReleased('OQC', $result);
        $detail['next_action'] = $detail['released'] ? 'RELEASED' : 'REWORK_OR_NCR';

        return $detail;
    }

    private function normalizeFqcCreate(array $data, int $operatorId): array
    {
        $workOrderNo = $this->requiredText($data['work_order_no'] ?? null, '工单号', 64);
        if (!preg_match('/^[A-Za-z0-9_.-]+$/', $workOrderNo)) {
            throw new BusinessException(422, '工单号只能包含字母、数字、点、横线和下划线');
        }
        $productId = (int) ($data['product_id'] ?? 0);
        $this->activeMaster('product', $productId, '产品');
        $processId = (int) ($data['process_id'] ?? 0);
        $process = $processId > 0 ? $this->activeMaster('process', $processId, '工序') : null;
        $workshop = $this->nullableText($data['workshop'] ?? null, '车间/产线', 64)
            ?: (string) ($process['workshop'] ?? '');
        if ($workshop === '') {
            throw new BusinessException(422, '车间/产线不能为空');
        }
        $orderQty = IqcJudgeCalculator::decimalQuantity($data['order_qty'] ?? null, '成品检验数量');
        $inspectDate = $this->requiredDate(
            trim((string) ($data['inspect_date'] ?? '')) ?: date('Y-m-d'),
            '检验日期'
        );
        $inspectorId = (int) ($data['inspector_id'] ?? 0) ?: $operatorId;
        if (!Db::name('user')->where('id', $inspectorId)->where('status', 1)->whereNull('deleted_at')->find()) {
            throw new BusinessException(422, '检验员不存在或已停用');
        }
        $sip = $this->findEffectiveSip(
            $productId,
            $processId,
            $inspectDate,
            (int) ($data['standard_id'] ?? 0)
        );

        return [
            'work_order_no' => $workOrderNo,
            'product_id' => $productId,
            'process_id' => $processId > 0 ? $processId : null,
            'workshop' => $workshop,
            'order_qty' => $orderQty,
            'inspect_date' => $inspectDate,
            'inspector_id' => $inspectorId,
            'remark' => $this->nullableText($data['remark'] ?? null, '备注', 255),
            'sip' => $sip,
        ];
    }

    private function evaluateResultRows(
        array $rows,
        mixed $rawResults,
        string $orderQty,
        string $unusedDefaultSampleQty,
        int $operatorId
    ): array {
        if (is_string($rawResults)) {
            $rawResults = json_decode($rawResults, true);
        }
        if (!is_array($rawResults) || $rawResults === []) {
            throw new BusinessException(422, '检验结果不能为空');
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
        $planIds = $this->positiveIds(array_column($standardMap, 'sample_plan_id'));
        $planMap = $planIds === [] ? [] : array_column(
            Db::name('sampling_plan')->whereIn('id', $planIds)->whereNull('deleted_at')->select()->toArray(),
            null,
            'id'
        );
        $itemIds = $this->positiveIds(array_column($standardMap, 'item_id'));
        $itemMap = $itemIds === [] ? [] : array_column(
            Db::name('inspection_item')->whereIn('id', $itemIds)->whereNull('deleted_at')
                ->field('id,item_code,item_name')->select()->toArray(),
            null,
            'id'
        );

        $updates = [];
        $defects = [];
        $judges = [];
        $sampleQty = '0';
        foreach ($rows as $row) {
            $standardItemId = (int) $row['standard_item_id'];
            if (!isset($rawByItem[$standardItemId]) || !isset($standardMap[$standardItemId])) {
                throw new BusinessException(422, '检验结果与 SIP 明细不一致');
            }
            $standardItem = $standardMap[$standardItemId];
            $planId = (int) ($standardItem['sample_plan_id'] ?? 0);
            $plan = $planId > 0 ? ($planMap[$planId] ?? null) : null;
            $raw = $rawByItem[$standardItemId];
            $inspected = IqcJudgeCalculator::decimalQuantity(
                $raw['qty_inspected'] ?? $row['qty_inspected'],
                '检验数量'
            );
            if (bccomp($inspected, $orderQty, 4) > 0) {
                throw new BusinessException(422, '检验数量不能大于送检数量');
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
            $remark = $this->nullableText($raw['remark'] ?? null, '检验明细备注', 255);
            $updates[] = [
                'id' => isset($row['id']) ? (int) $row['id'] : null,
                'measured_value' => $measured === null || $measured === '' ? null : trim((string) $measured),
                'qty_inspected' => $inspected,
                'qty_defect' => $defectQty,
                'judge' => $judge,
                'remark' => $remark,
                'updated_by' => $operatorId,
            ];
            if ($judge === 2) {
                $item = $itemMap[(int) ($standardItem['item_id'] ?? 0)] ?? [];
                $defects[] = [
                    'item_name' => (string) ($item['item_name'] ?? ('SIP明细#' . $standardItemId)),
                    'qty' => bccomp($defectQty, '0', 4) > 0 ? $defectQty : '1',
                    'remark' => $remark ?? '',
                ];
            }
        }

        return [$updates, $defects, $sampleQty, IqcJudgeCalculator::judgeOrder($judges)];
    }

    private function findEffectiveSip(int $productId, int $processId, string $inspectDate, int $standardId): array
    {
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

        foreach ([[2, $productId], [3, $processId]] as [$stdType, $targetId]) {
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

    private function findSipForExistingOrder(array $order, string $type): array
    {
        $standardIds = Db::name('inspection_result')->where('order_id', (int) $order['id'])
            ->whereNull('deleted_at')->column('standard_item_id');
        $standardId = $standardIds === [] ? 0 : (int) Db::name('standard_item')
            ->whereIn('id', $standardIds)->whereNull('deleted_at')->value('standard_id');
        $sip = $standardId > 0 ? Db::name('inspection_standard')->where('id', $standardId)
            ->where('status', 2)->whereNull('deleted_at')->find() : null;
        if (!$sip) {
            throw new BusinessException(4009, $type . ' 检验单引用的 SIP 已失效，不能继续判定');
        }

        return $sip;
    }

    private function prepareSipRows(array $sip, string $orderQty): array
    {
        $rows = Db::name('standard_item')->where('standard_id', (int) $sip['id'])->where('status', 1)
            ->whereNull('deleted_at')->order('seq')->order('id')->select()->toArray();
        if ($rows === []) {
            throw new BusinessException(4009, '生效 SIP 没有可用检验明细');
        }
        $planIds = $this->positiveIds(array_column($rows, 'sample_plan_id'));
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
                    throw new BusinessException(4009, '抽样方案不适用于当前成品批量');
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

    private function refreshDefects(int $orderId, array $defects, int $operatorId): void
    {
        Db::name('defect_record')->where('order_id', $orderId)->whereNull('deleted_at')->update([
            'status' => 0,
            'deleted_at' => date('Y-m-d H:i:s'),
            'updated_by' => $operatorId,
        ]);
        foreach ($defects as $defect) {
            Db::name('defect_record')->insert([
                'order_id' => $orderId,
                'defect_qty' => $defect['qty'],
                'defect_desc' => $defect['item_name'] . ($defect['remark'] !== '' ? '：' . $defect['remark'] : ''),
                'severity' => 1,
                'handler_id' => $operatorId,
                'status' => 1,
                'created_by' => $operatorId,
                'updated_by' => $operatorId,
            ]);
        }
    }

    private function createNcrIfMissing(array $order, string $sourceType, array $defects, int $operatorId): ?string
    {
        $existing = Db::name('nonconformance')->where('source_type', $sourceType)
            ->where('order_id', (int) $order['id'])->whereNull('deleted_at')->find();
        if ($existing) {
            return (string) $existing['ncr_no'];
        }
        $totalQty = '0';
        $descriptions = [];
        foreach ($defects as $defect) {
            $totalQty = bcadd($totalQty, (string) $defect['qty'], 4);
            $descriptions[] = (string) $defect['item_name'];
        }
        if (bccomp($totalQty, '0', 4) <= 0) {
            $totalQty = '1';
        }
        $defectDesc = implode('；', array_unique($descriptions));
        if ($defectDesc === '') {
            $defectDesc = $sourceType === 'OQC' ? 'OQC 出货检验不合格' : 'FQC 成品检验不合格';
        }
        if (mb_strlen($defectDesc) > 500) {
            $defectDesc = mb_substr($defectDesc, 0, 500);
        }
        $ncrNo = (new CodeRuleService())->next('NCR');
        Db::name('nonconformance')->insert([
            'ncr_no' => $ncrNo,
            'source_type' => $sourceType,
            'order_id' => (int) $order['id'],
            'lot_id' => $order['lot_id'] ?? null,
            'defect_desc' => $defectDesc,
            'qty' => $totalQty,
            'status' => 1,
            'owner_id' => $operatorId,
            'remark' => '由' . $sourceType . '判定不合格自动生成',
            'created_by' => $operatorId,
            'updated_by' => $operatorId,
        ]);

        return $ncrNo;
    }

    private function insertOqcIfMissing(array $fqc, array $resultRows, string $sampleQty, int $operatorId): string
    {
        $existing = Db::name('inspection_order')->where('inspection_type', 'OQC')
            ->where('ref_type', 'fqc')->where('ref_id', (int) $fqc['id'])->whereNull('deleted_at')->find();
        if ($existing) {
            return (string) $existing['order_no'];
        }
        $orderNo = (new CodeRuleService())->next('OQC');
        $oqcId = (int) Db::name('inspection_order')->insertGetId([
            'order_no' => $orderNo,
            'inspection_type' => 'OQC',
            'ref_type' => 'fqc',
            'ref_id' => (int) $fqc['id'],
            'product_id' => $fqc['product_id'],
            'process_id' => $fqc['process_id'],
            'workshop' => $fqc['workshop'],
            'work_order_no' => $fqc['work_order_no'],
            'order_qty' => $fqc['order_qty'],
            'sample_qty' => $sampleQty,
            'inspector_id' => $operatorId,
            'inspect_date' => date('Y-m-d'),
            'status' => 1,
            'remark' => 'FQC ' . $fqc['order_no'] . ' 合格后自动生成',
            'created_by' => $operatorId,
            'updated_by' => $operatorId,
        ]);
        foreach ($resultRows as $row) {
            $row['order_id'] = $oqcId;
            $row['created_by'] = $operatorId;
            $row['updated_by'] = $operatorId;
            Db::name('inspection_result')->insert($row);
        }

        return $orderNo;
    }

    private function assertFqcReleased(array $oqc): void
    {
        if ((string) ($oqc['ref_type'] ?? '') !== 'fqc' || (int) ($oqc['ref_id'] ?? 0) <= 0) {
            throw new BusinessException(4009, 'OQC 检验单未关联有效的 FQC 成品检验');
        }
        $fqc = Db::name('inspection_order')->where('id', (int) $oqc['ref_id'])
            ->where('inspection_type', 'FQC')->whereNull('deleted_at')->find();
        if (!$fqc || !FqcOqcState::fqcAllowsOqc((int) $fqc['status'], (int) $fqc['result'])) {
            throw new BusinessException(4009, 'FQC 未通过，禁止执行 OQC 放行判定');
        }
    }

    private function attachOrderMetadata(array &$rows): void
    {
        if ($rows === []) {
            return;
        }
        $orderIds = array_map(static fn (array $row): int => (int) $row['id'], $rows);
        $productIds = $this->positiveIds(array_column($rows, 'product_id'));
        $processIds = $this->positiveIds(array_column($rows, 'process_id'));
        $userIds = $this->positiveIds(array_column($rows, 'inspector_id'));
        $refIds = $this->positiveIds(array_column($rows, 'ref_id'));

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
        $refMap = $refIds === [] ? [] : array_column(
            Db::name('inspection_order')->whereIn('id', $refIds)->field('id,order_no,inspection_type')->select()->toArray(),
            null,
            'id'
        );
        $results = Db::name('inspection_result')->whereIn('order_id', $orderIds)->whereNull('deleted_at')
            ->order('id')->select()->toArray();
        $standardIds = $this->positiveIds(array_column($results, 'standard_item_id'));
        $itemIds = $this->positiveIds(array_column($results, 'item_id'));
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
        $planIds = $this->positiveIds(array_column($standardMap, 'sample_plan_id'));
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
        $ncrMap = array_column(
            Db::name('nonconformance')->whereIn('order_id', $orderIds)->whereNull('deleted_at')->select()->toArray(),
            null,
            'order_id'
        );
        $fqcIds = $this->positiveIds(array_map(
            static fn (array $row): int => (string) $row['inspection_type'] === 'FQC' ? (int) $row['id'] : 0,
            $rows
        ));
        $oqcMap = $fqcIds === [] ? [] : array_column(
            Db::name('inspection_order')->where('inspection_type', 'OQC')->where('ref_type', 'fqc')
                ->whereIn('ref_id', $fqcIds)->whereNull('deleted_at')->field('id,ref_id,order_no,status,result')->select()->toArray(),
            null,
            'ref_id'
        );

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
            $row['ncr_no'] = $ncrMap[(int) $row['id']]['ncr_no'] ?? null;
            $row['ref_order_no'] = $refMap[(int) ($row['ref_id'] ?? 0)]['order_no'] ?? null;
            $row['fqc_order_no'] = (string) $row['inspection_type'] === 'OQC' ? $row['ref_order_no'] : null;
            $linkedOqc = $oqcMap[(int) $row['id']] ?? null;
            $row['oqc_generated'] = $linkedOqc !== null;
            $row['oqc_order_no'] = $linkedOqc['order_no'] ?? null;
            $row['released'] = (string) $row['inspection_type'] === 'OQC'
                && FqcOqcState::isReleased('OQC', (int) ($row['result'] ?? 0))
                && (int) $row['status'] === 3;
            $row['next_action'] = $this->nextAction($row);
        }
    }

    private function nextAction(array $row): string
    {
        $type = (string) $row['inspection_type'];
        $status = (int) $row['status'];
        $result = (int) ($row['result'] ?? 0);
        if ($type === 'FQC') {
            if ($status < 3) {
                return 'FQC_PENDING';
            }
            if ($result === 1) {
                return !empty($row['oqc_generated']) ? 'OQC_PENDING' : 'OQC_REQUIRED';
            }

            return 'REWORK_OR_NCR';
        }
        if ($status < 3) {
            return 'OQC_PENDING';
        }

        return $result === 1 ? 'RELEASED' : 'REWORK_OR_NCR';
    }

    private function findOrder(int $id, string $type): array
    {
        $type = $this->normalizeType($type);
        $row = Db::name('inspection_order')->where('id', $id)->where('inspection_type', $type)
            ->whereNull('deleted_at')->find();
        if (!$row) {
            throw new BusinessException(4004, $type . ' 检验单不存在');
        }

        return $row;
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

    private function normalizeType(string $type): string
    {
        $type = strtoupper(trim($type));
        if (!in_array($type, self::ORDER_TYPES, true)) {
            throw new BusinessException(422, '检验类型只能为 FQC 或 OQC');
        }

        return $type;
    }

    private function positiveIds(array $values): array
    {
        return array_values(array_unique(array_filter(array_map(
            static fn (mixed $value): int => (int) $value,
            $values
        ))));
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
}
