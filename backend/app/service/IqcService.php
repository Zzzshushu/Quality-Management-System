<?php

namespace app\service;

use app\exception\BusinessException;
use DateTimeImmutable;
use think\facade\Db;

class IqcService
{
    private const LOT_STATUS = [
        1 => '待检', 2 => '检验中', 3 => '合格', 4 => '不合格', 5 => '特采',
    ];

    public function lots(array $filters, int $page, int $pageSize): array
    {
        $query = Db::name('incoming_lot')->whereNull('deleted_at');
        if (!empty($filters['id'])) {
            $query->where('id', (int) $filters['id']);
        }
        $keyword = trim((string) ($filters['keyword'] ?? ''));
        if ($keyword !== '') {
            $query->where(function ($q) use ($keyword): void {
                $q->whereLike('lot_no', '%' . $keyword . '%')
                    ->whereLike('po_no', '%' . $keyword . '%', 'OR')
                    ->whereLike('warehouse', '%' . $keyword . '%', 'OR');
            });
        }
        foreach (['supplier_id', 'material_id', 'lot_status'] as $field) {
            if (isset($filters[$field]) && $filters[$field] !== '') {
                $query->where($field, (int) $filters[$field]);
            }
        }

        $total = (clone $query)->count();
        $rows = $query->order('id', 'desc')->page($page, $pageSize)->select()->toArray();
        $this->attachLotMetadata($rows);

        return [$rows, $total];
    }

    public function saveLot(array $data, int $operatorId): array
    {
        $id = (int) ($data['id'] ?? 0);
        $existing = null;
        if ($id > 0) {
            $existing = $this->findLot($id);
            if ((int) $existing['lot_status'] !== 1) {
                throw new BusinessException(4009, '只有待检批次可以编辑');
            }
            if ($this->activeOrderForLot($id)) {
                throw new BusinessException(4009, '批次已开 IQC 检验单，不能编辑');
            }
        }

        $lotNo = $this->requiredText($data['lot_no'] ?? null, '批次号', 64);
        if (!preg_match('/^[A-Za-z0-9_.-]+$/', $lotNo)) {
            throw new BusinessException(422, '批次号只能包含字母、数字、点、横线和下划线');
        }
        $supplierId = (int) ($data['supplier_id'] ?? 0);
        $materialId = (int) ($data['material_id'] ?? 0);
        if ($supplierId <= 0 || $materialId <= 0) {
            throw new BusinessException(422, '供应商和物料不能为空');
        }

        $supplier = Db::name('supplier')->where('id', $supplierId)->where('status', 1)->whereNull('deleted_at')->find();
        $material = Db::name('material')->where('id', $materialId)->where('status', 1)->whereNull('deleted_at')->find();
        if (!$supplier) {
            throw new BusinessException(422, '供应商不存在或已停用');
        }
        if (!$material) {
            throw new BusinessException(422, '物料不存在或已停用');
        }
        if (!empty($material['supplier_id']) && (int) $material['supplier_id'] !== $supplierId) {
            throw new BusinessException(422, '来料供应商与物料默认供应商不一致');
        }

        $qty = IqcJudgeCalculator::decimalQuantity($data['qty'] ?? null, '来料数量');
        $duplicate = Db::name('incoming_lot')->where('lot_no', $lotNo)->whereNull('deleted_at');
        if ($id > 0) {
            $duplicate->where('id', '<>', $id);
        }
        if ($duplicate->find()) {
            throw new BusinessException(422, '批次号已存在');
        }

        $fields = [
            'lot_no' => $lotNo,
            'supplier_id' => $supplierId,
            'material_id' => $materialId,
            'po_no' => $this->nullableText($data['po_no'] ?? null, '采购单号', 64),
            'qty' => $qty,
            'arrival_date' => $this->nullableDate($data['arrival_date'] ?? null, '到货日期'),
            'lot_status' => 1,
            'warehouse' => $this->nullableText($data['warehouse'] ?? null, '仓库', 64),
            'remark' => $this->nullableText($data['remark'] ?? null, '备注', 255),
            'updated_by' => $operatorId,
        ];
        if ($id > 0) {
            Db::name('incoming_lot')->where('id', $id)->update($fields);
        } else {
            $fields['created_by'] = $operatorId;
            $id = (int) Db::name('incoming_lot')->insertGetId($fields);
        }

        return $this->lotDetail($id);
    }

    public function orders(array $filters, int $page, int $pageSize): array
    {
        $query = Db::name('inspection_order')
            ->where('inspection_type', 'IQC')
            ->whereNull('deleted_at');
        if (!empty($filters['id'])) {
            $query->where('id', (int) $filters['id']);
        }
        foreach (['lot_id', 'material_id', 'status', 'result'] as $field) {
            if (isset($filters[$field]) && $filters[$field] !== '') {
                $query->where($field, (int) $filters[$field]);
            }
        }
        $keyword = trim((string) ($filters['keyword'] ?? ''));
        if ($keyword !== '') {
            $query->whereLike('order_no', '%' . $keyword . '%');
        }

        $total = (clone $query)->count();
        $rows = $query->order('id', 'desc')->page($page, $pageSize)->select()->toArray();
        $this->attachOrderMetadata($rows);

        return [$rows, $total];
    }

    public function saveOrder(array $data, int $operatorId): array
    {
        $id = (int) ($data['id'] ?? 0);
        $existing = $id > 0 ? $this->findOrder($id) : null;
        if ($existing && (int) $existing['status'] !== 1) {
            throw new BusinessException(4009, '只有待检状态的 IQC 检验单可以编辑');
        }

        $lotId = $existing ? (int) $existing['lot_id'] : (int) ($data['lot_id'] ?? 0);
        if ($lotId <= 0) {
            throw new BusinessException(422, '来料批次不能为空');
        }
        $lot = $this->findLot($lotId);
        if (!$existing) {
            if ((int) $lot['lot_status'] !== 1) {
                throw new BusinessException(4009, '只有待检批次可以开 IQC 检验单');
            }
            if ($this->activeOrderForLot($lotId)) {
                throw new BusinessException(4009, '该批次已存在有效 IQC 检验单');
            }
        }

        $material = Db::name('material')->where('id', (int) $lot['material_id'])->whereNull('deleted_at')->find();
        if (!$material) {
            throw new BusinessException(422, '来料物料不存在');
        }
        $inspectDate = $this->nullableDate($data['inspect_date'] ?? null, '检验日期') ?: date('Y-m-d');
        $sip = $this->findEffectiveSip((int) $lot['material_id'], $inspectDate);
        [$sampleRows, $sampleQty] = $this->prepareSipRows($sip, (string) $lot['qty']);
        if ($sampleRows === []) {
            throw new BusinessException(4009, '生效 SIP 没有可用检验明细');
        }

        $inspectorId = (int) ($data['inspector_id'] ?? 0) ?: $operatorId;
        if (!Db::name('user')->where('id', $inspectorId)->where('status', 1)->whereNull('deleted_at')->find()) {
            throw new BusinessException(422, '检验员不存在或已停用');
        }
        $remark = $this->nullableText($data['remark'] ?? null, '备注', 255);
        $orderNo = $existing ? (string) $existing['order_no'] : trim((string) ($data['order_no'] ?? ''));
        if ($orderNo === '') {
            $orderNo = (new CodeRuleService())->next('IQC');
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
            'inspection_type' => 'IQC',
            'ref_type' => 'incoming_lot',
            'ref_id' => $lotId,
            'material_id' => (int) $lot['material_id'],
            'lot_id' => $lotId,
            'order_qty' => (string) $lot['qty'],
            'sample_qty' => $sampleQty,
            'inspector_id' => $inspectorId,
            'inspect_date' => $inspectDate,
            'status' => 1,
            'remark' => $remark,
            'updated_by' => $operatorId,
        ];

        $savedId = Db::transaction(function () use ($id, $fields, $sampleRows, $lotId, $operatorId): int {
            if ($id > 0) {
                Db::name('inspection_order')->where('id', $id)->update($fields);
            } else {
                $fields['created_by'] = $operatorId;
                $id = (int) Db::name('inspection_order')->insertGetId($fields);
                foreach ($sampleRows as $row) {
                    $row['order_id'] = $id;
                    $row['created_by'] = $operatorId;
                    $row['updated_by'] = $operatorId;
                    Db::name('inspection_result')->insert($row);
                }
            }
            Db::name('incoming_lot')->where('id', $lotId)->update([
                'lot_status' => 2,
                'updated_by' => $operatorId,
            ]);

            return $id;
        });

        return $this->orderDetail($savedId);
    }

    public function judge(array $data, int $operatorId): array
    {
        $orderId = (int) ($data['order_id'] ?? 0);
        if ($orderId <= 0) {
            throw new BusinessException(422, '检验单 ID 不能为空');
        }
        $ncrNo = Db::transaction(fn (): ?string => $this->judgeLocked($orderId, $data, $operatorId));
        $detail = $this->orderDetail($orderId);
        $detail['ncr_no'] = $detail['ncr_no'] ?? $ncrNo;

        return $detail;
    }

    private function judgeLocked(int $orderId, array $data, int $operatorId): ?string
    {
        $order = $this->findOrder($orderId, true);
        if (!in_array((int) $order['status'], [1, 2], true)) {
            throw new BusinessException(4009, '当前检验单状态不能重复判定');
        }

        $results = Db::name('inspection_result')->where('order_id', $orderId)->whereNull('deleted_at')->order('id')->select()->toArray();
        if ($results === []) {
            throw new BusinessException(4009, '检验单没有待录入结果');
        }
        $rawResults = $data['results'] ?? [];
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

        $standardIds = array_values(array_unique(array_filter(array_map(
            static fn (array $row): int => (int) ($row['standard_item_id'] ?? 0),
            $results
        ))));
        $standardRows = Db::name('standard_item')->whereIn('id', $standardIds)->whereNull('deleted_at')->select()->toArray();
        $standardMap = array_column($standardRows, null, 'id');
        $planIds = array_values(array_unique(array_filter(array_map(
            static fn (array $row): int => (int) ($row['sample_plan_id'] ?? 0),
            $standardRows
        ))));
        $planMap = [];
        if ($planIds !== []) {
            foreach (Db::name('sampling_plan')->whereIn('id', $planIds)->whereNull('deleted_at')->select()->toArray() as $row) {
                $planMap[(int) $row['id']] = $row;
            }
        }
        $itemIds = array_values(array_unique(array_filter(array_map(
            static fn (array $row): int => (int) ($row['item_id'] ?? 0),
            $standardRows
        ))));
        $itemRows = $itemIds === [] ? [] : Db::name('inspection_item')->whereIn('id', $itemIds)
            ->whereNull('deleted_at')->field('id,item_code,item_name')->select()->toArray();
        $itemMap = array_column($itemRows, null, 'id');

        $updates = [];
        $judges = [];
        $defects = [];
        $sampleQty = '0';
        foreach ($results as $row) {
            $standardItemId = (int) $row['standard_item_id'];
            if (!isset($standardMap[$standardItemId])) {
                throw new BusinessException(4009, '检验单引用的 SIP 明细已不存在');
            }
            if (!isset($rawByItem[$standardItemId])) {
                throw new BusinessException(422, '检验单存在未录入的 SIP 明细');
            }
            $standardItem = $standardMap[$standardItemId];
            $planId = (int) ($standardItem['sample_plan_id'] ?? 0);
            $plan = $planId > 0 ? ($planMap[$planId] ?? null) : null;
            $raw = $rawByItem[$standardItemId];
            $inspected = IqcJudgeCalculator::decimalQuantity(
                $raw['qty_inspected'] ?? $row['qty_inspected'] ?? ($plan['sample_size'] ?? 0),
                '检验数量'
            );
            if (bccomp($inspected, (string) $order['order_qty'], 4) > 0) {
                throw new BusinessException(422, '检验数量不能大于送检数量');
            }
            $expectedSample = (string) $order['order_qty'];
            if (
                $plan !== null && (int) ($plan['sample_size'] ?? 0) > 0
                && bccomp((string) $plan['sample_size'], (string) $order['order_qty'], 4) < 0
            ) {
                $expectedSample = (string) (int) $plan['sample_size'];
            }
            if (bccomp($inspected, $expectedSample, 4) !== 0) {
                throw new BusinessException(422, '检验数量必须等于匹配的抽样方案样本量');
            }
            $defectQty = IqcJudgeCalculator::defectQuantity(
                $raw['qty_defect'] ?? $row['qty_defect'] ?? 0,
                '不良数量',
                $inspected
            );
            $measured = array_key_exists('measured_value', $raw) ? $raw['measured_value'] : $row['measured_value'];
            $judge = IqcJudgeCalculator::judgeItem(
                $standardItem,
                ['measured_value' => $measured, 'qty_inspected' => $inspected, 'qty_defect' => $defectQty],
                $plan
            );
            $judges[] = $judge;
            if (bccomp($inspected, $sampleQty, 4) > 0) {
                $sampleQty = $inspected;
            }
            $updates[] = [
                'id' => (int) $row['id'],
                'measured_value' => $measured === null || $measured === '' ? null : trim((string) $measured),
                'qty_inspected' => $inspected,
                'qty_defect' => $defectQty,
                'judge' => $judge,
                'remark' => $this->nullableText($raw['remark'] ?? $row['remark'] ?? null, '检验明细备注', 255),
                'updated_by' => $operatorId,
            ];
            if ($judge === 2) {
                $item = $itemMap[(int) ($standardItem['item_id'] ?? 0)] ?? null;
                $defects[] = [
                    'item_name' => (string) ($item['item_name'] ?? ('SIP明细#' . $standardItemId)),
                    'qty' => bccomp($defectQty, '0', 4) > 0 ? $defectQty : '1',
                    'remark' => trim((string) ($raw['remark'] ?? '')),
                ];
            }
        }
        $result = IqcJudgeCalculator::judgeOrder($judges);
        foreach ($updates as $row) {
            $resultId = (int) $row['id'];
            unset($row['id']);
            Db::name('inspection_result')->where('id', $resultId)->update($row);
        }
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
        Db::name('inspection_order')->where('id', $orderId)->update([
            'sample_qty' => $sampleQty,
            'status' => 3,
            'result' => $result,
            'remark' => $this->nullableText($data['remark'] ?? $order['remark'] ?? null, '检验单备注', 255),
            'updated_by' => $operatorId,
        ]);
        Db::name('incoming_lot')->where('id', (int) $order['lot_id'])->update([
            'lot_status' => $result === 1 ? 3 : ($result === 2 ? 4 : 5),
            'updated_by' => $operatorId,
        ]);

        $existingNcr = $this->activeNcrForOrder($orderId);
        if ($existingNcr) {
            return (string) $existingNcr['ncr_no'];
        }
        if ($result !== 2) {
            return null;
        }
        $ncrNo = (new CodeRuleService())->next('NCR');
        $this->insertNcr($order, $defects, $ncrNo, $operatorId, []);

        return $ncrNo;
    }

    public function createNcr(array $data, int $operatorId): array
    {
        $orderId = (int) ($data['order_id'] ?? 0);
        if ($orderId <= 0) {
            throw new BusinessException(422, '检验单 ID 不能为空');
        }
        $connection = Db::connect();
        // After waiting for the order lock, the NCR lookup must see the other request's commit.
        $connection->execute('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
        $id = $connection->transaction(fn (): int => $this->createNcrLocked($orderId, $data, $operatorId));

        return $this->ncrDetail($id);
    }

    private function createNcrLocked(int $orderId, array $data, int $operatorId): int
    {
        $order = $this->findOrder($orderId, true);
        if ((int) $order['status'] !== 3 || (int) $order['result'] !== 2) {
            throw new BusinessException(4009, '只有判定不合格的检验单可以转 NCR');
        }
        $existing = $this->activeNcrForOrder($orderId);
        if ($existing) {
            return (int) $existing['id'];
        }

        $defectRows = Db::name('defect_record')->where('order_id', $orderId)->whereNull('deleted_at')->select()->toArray();
        $defects = [];
        $totalQty = '0';
        foreach ($defectRows as $row) {
            $defects[] = ['item_name' => (string) $row['defect_desc'], 'qty' => (string) $row['defect_qty']];
            $totalQty = bcadd($totalQty, (string) $row['defect_qty'], 4);
        }
        $ncrNo = (new CodeRuleService())->next('NCR');
        return $this->insertNcr($order, $defects, $ncrNo, $operatorId, $data, $totalQty);
    }

    private function activeNcrForOrder(int $orderId): ?array
    {
        return Db::name('nonconformance')->where('source_type', 'IQC')
            ->where('order_id', $orderId)->whereNull('deleted_at')->find();
    }

    private function insertNcr(
        array $order,
        array $defects,
        string $ncrNo,
        int $operatorId,
        array $data,
        ?string $totalQty = null
    ): int {
        $ownerId = (int) ($data['owner_id'] ?? 0) ?: $operatorId;
        if (!Db::name('user')->where('id', $ownerId)->whereNull('deleted_at')->find()) {
            throw new BusinessException(422, 'NCR 责任人不存在');
        }
        $disposition = isset($data['disposition']) && $data['disposition'] !== ''
            ? (int) $data['disposition']
            : null;
        if ($disposition !== null && !in_array($disposition, [1, 2, 3, 4, 5], true)) {
            throw new BusinessException(422, 'NCR 处置方式不正确');
        }
        if ($totalQty === null) {
            $totalQty = '0';
            foreach ($defects as $defect) {
                $totalQty = bcadd($totalQty, (string) $defect['qty'], 4);
            }
        }
        if (bccomp($totalQty, '0', 4) <= 0) {
            $totalQty = '1';
        }
        $descriptions = array_map(static fn (array $row): string => (string) $row['item_name'], $defects);
        $defectDesc = trim((string) ($data['defect_desc'] ?? ''));
        if ($defectDesc === '') {
            $defectDesc = implode('；', $descriptions) ?: 'IQC 来料检验不合格';
        }
        if (mb_strlen($defectDesc) > 500) {
            throw new BusinessException(422, '不良描述不能超过 500 位');
        }

        return (int) Db::name('nonconformance')->insertGetId([
            'ncr_no' => $ncrNo,
            'source_type' => 'IQC',
            'order_id' => (int) $order['id'],
            'lot_id' => (int) $order['lot_id'],
            'defect_desc' => $defectDesc,
            'qty' => $totalQty,
            'disposition' => $disposition,
            'status' => 1,
            'owner_id' => $ownerId,
            'remark' => $this->nullableText($data['remark'] ?? null, 'NCR 备注', 255),
            'created_by' => $operatorId,
            'updated_by' => $operatorId,
        ]);
    }

    private function findEffectiveSip(int $materialId, string $inspectDate): array
    {
        $sip = Db::name('inspection_standard')
            ->where('std_type', 1)
            ->where('target_id', $materialId)
            ->where('status', 2)
            ->where(function ($q) use ($inspectDate): void {
                $q->whereNull('effective_date')->whereOr('effective_date', '<=', $inspectDate);
            })
            ->whereNull('deleted_at')
            ->order('effective_date', 'desc')->order('id', 'desc')->find();
        if (!$sip) {
            throw new BusinessException(4009, '该物料没有当前生效的物料类 SIP');
        }

        return $sip;
    }

    private function prepareSipRows(array $sip, string $lotQty): array
    {
        $rows = Db::name('standard_item')
            ->where('standard_id', (int) $sip['id'])
            ->where('status', 1)
            ->whereNull('deleted_at')
            ->order('seq')->order('id')->select()->toArray();
        if ($rows === []) {
            throw new BusinessException(4009, '生效 SIP 没有可用检验明细');
        }
        $planIds = array_values(array_unique(array_filter(array_map(
            static fn (array $row): int => (int) ($row['sample_plan_id'] ?? 0),
            $rows
        ))));
        $plans = [];
        if ($planIds !== []) {
            foreach (Db::name('sampling_plan')->whereIn('id', $planIds)->where('status', 1)->whereNull('deleted_at')->select()->toArray() as $plan) {
                $plans[(int) $plan['id']] = $plan;
            }
        }

        $sampleQty = '0';
        $result = [];
        foreach ($rows as $row) {
            $planId = (int) ($row['sample_plan_id'] ?? 0);
            $sampleSize = $lotQty;
            if ($planId > 0) {
                $plan = $plans[$planId] ?? null;
                if (!$plan) {
                    throw new BusinessException(4009, 'SIP 明细引用的抽样方案不存在或已停用');
                }
                if (
                    bccomp($lotQty, (string) (int) $plan['lot_min'], 4) < 0
                    || ((int) $plan['lot_max'] > 0 && bccomp($lotQty, (string) (int) $plan['lot_max'], 4) > 0)
                ) {
                    throw new BusinessException(4009, '抽样方案不适用于当前来料批量');
                }
                if ((int) $plan['sample_size'] > 0 && bccomp((string) $plan['sample_size'], $lotQty, 4) < 0) {
                    $sampleSize = (string) (int) $plan['sample_size'];
                }
            }
            if (bccomp($sampleSize, $sampleQty, 4) > 0) {
                $sampleQty = $sampleSize;
            }
            $result[] = [
                'standard_item_id' => (int) $row['id'],
                'item_id' => (int) $row['item_id'],
                'measured_value' => null,
                'qty_inspected' => $sampleSize,
                'qty_defect' => '0',
                'judge' => null,
            ];
        }

        return [$result, $sampleQty];
    }

    private function attachLotMetadata(array &$rows): void
    {
        if ($rows === []) {
            return;
        }
        $supplierIds = array_values(array_unique(array_filter(array_map(
            static fn (array $r): int => (int) $r['supplier_id'],
            $rows
        ))));
        $materialIds = array_values(array_unique(array_filter(array_map(
            static fn (array $r): int => (int) $r['material_id'],
            $rows
        ))));
        $suppliers = $supplierIds === [] ? [] : Db::name('supplier')->whereIn('id', $supplierIds)
            ->field('id,supplier_code,supplier_name')->select()->toArray();
        $materials = $materialIds === [] ? [] : Db::name('material')->whereIn('id', $materialIds)
            ->field('id,material_code,material_name,spec,unit')->select()->toArray();
        $supplierMap = array_column($suppliers, null, 'id');
        $materialMap = array_column($materials, null, 'id');
        $lotIds = array_map(static fn (array $r): int => (int) $r['id'], $rows);
        $orders = Db::name('inspection_order')->whereIn('lot_id', $lotIds)
            ->where('inspection_type', 'IQC')->whereNull('deleted_at')
            ->field('id,order_no,lot_id,status,result')->select()->toArray();
        $orderMap = array_column($orders, null, 'lot_id');
        foreach ($rows as &$row) {
            $supplier = $supplierMap[(int) $row['supplier_id']] ?? [];
            $material = $materialMap[(int) $row['material_id']] ?? [];
            $order = $orderMap[(int) $row['id']] ?? [];
            $row['supplier_code'] = $supplier['supplier_code'] ?? null;
            $row['supplier_name'] = $supplier['supplier_name'] ?? null;
            $row['material_code'] = $material['material_code'] ?? null;
            $row['material_name'] = $material['material_name'] ?? null;
            $row['material_spec'] = $material['spec'] ?? null;
            $row['unit'] = $material['unit'] ?? null;
            $row['order_id'] = isset($order['id']) ? (int) $order['id'] : null;
            $row['order_no'] = $order['order_no'] ?? null;
            $row['order_status'] = isset($order['status']) ? (int) $order['status'] : null;
            $row['order_result'] = isset($order['result']) ? (int) $order['result'] : null;
            $row['status_name'] = self::LOT_STATUS[(int) $row['lot_status']] ?? null;
        }
    }

    private function attachOrderMetadata(array &$rows): void
    {
        if ($rows === []) {
            return;
        }
        $orderIds = array_map(static fn (array $r): int => (int) $r['id'], $rows);
        $lotIds = array_values(array_unique(array_filter(array_map(
            static fn (array $r): int => (int) $r['lot_id'],
            $rows
        ))));
        $userIds = array_values(array_unique(array_filter(array_map(
            static fn (array $r): int => (int) $r['inspector_id'],
            $rows
        ))));
        $lots = $lotIds === [] ? [] : Db::name('incoming_lot')->whereIn('id', $lotIds)->select()->toArray();
        $this->attachLotMetadata($lots);
        $lotMap = array_column($lots, null, 'id');
        $users = $userIds === [] ? [] : Db::name('user')->whereIn('id', $userIds)->field('id,real_name')->select()->toArray();
        $userMap = array_column($users, null, 'id');

        $results = Db::name('inspection_result')->whereIn('order_id', $orderIds)
            ->whereNull('deleted_at')->order('id')->select()->toArray();
        $standardIds = array_values(array_unique(array_filter(array_map(
            static fn (array $r): int => (int) $r['standard_item_id'],
            $results
        ))));
        $itemIds = array_values(array_unique(array_filter(array_map(
            static fn (array $r): int => (int) $r['item_id'],
            $results
        ))));
        $standards = $standardIds === [] ? [] : Db::name('standard_item')->whereIn('id', $standardIds)->select()->toArray();
        $standardMap = array_column($standards, null, 'id');
        $items = $itemIds === [] ? [] : Db::name('inspection_item')->whereIn('id', $itemIds)
            ->field('id,item_code,item_name,unit')->select()->toArray();
        $itemMap = array_column($items, null, 'id');
        $planIds = array_values(array_unique(array_filter(array_map(
            static fn (array $r): int => (int) $r['sample_plan_id'],
            $standards
        ))));
        $plans = $planIds === [] ? [] : Db::name('sampling_plan')->whereIn('id', $planIds)->select()->toArray();
        $planMap = array_column($plans, null, 'id');
        $resultMap = [];
        foreach ($results as $result) {
            $standard = $standardMap[(int) $result['standard_item_id']] ?? [];
            $item = $itemMap[(int) $result['item_id']] ?? [];
            $plan = $planMap[(int) ($standard['sample_plan_id'] ?? 0)] ?? [];
            $result['item_code'] = $item['item_code'] ?? null;
            $result['item_name'] = $item['item_name'] ?? null;
            $result['item_unit'] = $item['unit'] ?? ($standard['unit'] ?? null);
            $result['lsl'] = $standard['lsl'] ?? null;
            $result['usl'] = $standard['usl'] ?? null;
            $result['target'] = $standard['target'] ?? null;
            $result['judge_type'] = isset($standard['judge_type']) ? (int) $standard['judge_type'] : null;
            $result['sample_plan_id'] = isset($standard['sample_plan_id']) ? (int) $standard['sample_plan_id'] : null;
            $result['sample_plan_code'] = $plan['plan_code'] ?? null;
            $result['ac'] = isset($plan['ac']) ? (int) $plan['ac'] : null;
            $result['re'] = isset($plan['re']) ? (int) $plan['re'] : null;
            $resultMap[(int) $result['order_id']][] = $result;
        }

        $defects = Db::name('defect_record')->whereIn('order_id', $orderIds)->whereNull('deleted_at')->select()->toArray();
        $defectMap = [];
        foreach ($defects as $defect) {
            $defectMap[(int) $defect['order_id']][] = $defect;
        }
        $ncrs = Db::name('nonconformance')->whereIn('order_id', $orderIds)
            ->where('source_type', 'IQC')->whereNull('deleted_at')->select()->toArray();
        $ncrMap = array_column($ncrs, null, 'order_id');
        foreach ($rows as &$row) {
            $lot = $lotMap[(int) $row['lot_id']] ?? [];
            $row['lot_no'] = $lot['lot_no'] ?? null;
            $row['supplier_id'] = $lot['supplier_id'] ?? null;
            $row['supplier_name'] = $lot['supplier_name'] ?? null;
            $row['material_code'] = $lot['material_code'] ?? null;
            $row['material_name'] = $lot['material_name'] ?? null;
            $row['inspector_name'] = $userMap[(int) $row['inspector_id']]['real_name'] ?? null;
            $row['results'] = $resultMap[(int) $row['id']] ?? [];
            $row['defects'] = $defectMap[(int) $row['id']] ?? [];
            $row['ncr_no'] = $ncrMap[(int) $row['id']]['ncr_no'] ?? null;
        }
    }

    private function lotDetail(int $id): array
    {
        [$rows] = $this->lots(['id' => $id], 1, 1);
        if ($rows === []) {
            throw new BusinessException(4004, '来料批次不存在');
        }
        return $rows[0];
    }

    private function orderDetail(int $id): array
    {
        [$rows] = $this->orders(['id' => $id], 1, 1);
        if ($rows === []) {
            throw new BusinessException(4004, 'IQC 检验单不存在');
        }
        return $rows[0];
    }

    private function ncrDetail(int $id): array
    {
        $row = Db::name('nonconformance')->where('id', $id)->whereNull('deleted_at')->find();
        if (!$row) {
            throw new BusinessException(4004, 'NCR 不存在');
        }
        return $row;
    }

    private function findLot(int $id): array
    {
        $row = Db::name('incoming_lot')->where('id', $id)->whereNull('deleted_at')->find();
        if (!$row) {
            throw new BusinessException(4004, '来料批次不存在');
        }
        return $row;
    }

    private function findOrder(int $id, bool $lock = false): array
    {
        $query = Db::name('inspection_order')
            ->where('id', $id)->where('inspection_type', 'IQC')->whereNull('deleted_at');
        if ($lock) {
            $query->lock(true);
        }
        $row = $query->find();
        if (!$row) {
            throw new BusinessException(4004, 'IQC 检验单不存在');
        }
        return $row;
    }

    private function activeOrderForLot(int $lotId): ?array
    {
        $row = Db::name('inspection_order')
            ->where('lot_id', $lotId)->where('inspection_type', 'IQC')
            ->whereNull('deleted_at')->find();
        return $row ?: null;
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

    private function nullableDate(mixed $value, string $label): ?string
    {
        $text = trim((string) ($value ?? ''));
        if ($text === '') {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $text);
        if (!$date || $date->format('Y-m-d') !== $text) {
            throw new BusinessException(422, $label . '格式必须为 YYYY-MM-DD');
        }
        return $text;
    }
}
