<?php

namespace app\service;

use app\exception\BusinessException;
use DateTimeImmutable;
use think\facade\Db;

class NcrService
{
    private const STATUS_NAMES = [
        NcrState::PENDING => '待处理',
        NcrState::REVIEWING => 'MRB 评审中',
        NcrState::DISPOSED => '已处置',
        NcrState::CLOSED => '已关闭',
    ];

    private const DISPOSITION_NAMES = [
        1 => '退货',
        2 => '让步接收',
        3 => '返工',
        4 => '挑选',
        5 => '报废',
    ];

    public function list(array $filters, int $page, int $pageSize): array
    {
        $query = Db::name('nonconformance')->whereNull('deleted_at');
        foreach (['id', 'order_id', 'lot_id', 'status', 'disposition', 'owner_id'] as $field) {
            if (isset($filters[$field]) && $filters[$field] !== '') {
                $query->where($field, (int) $filters[$field]);
            }
        }

        $sourceType = strtoupper(trim((string) ($filters['source_type'] ?? '')));
        if ($sourceType !== '') {
            $query->where('source_type', $sourceType);
        }

        $keyword = trim((string) ($filters['keyword'] ?? ''));
        if ($keyword !== '') {
            $matchingOrderIds = Db::name('inspection_order')->whereNull('deleted_at')
                ->where(function ($q) use ($keyword): void {
                    $q->whereLike('order_no', '%' . $keyword . '%')
                        ->whereOr('work_order_no', 'like', '%' . $keyword . '%');
                })->column('id');
            $query->where(function ($q) use ($keyword, $matchingOrderIds): void {
                $q->whereLike('ncr_no', '%' . $keyword . '%')
                    ->whereOr('defect_desc', 'like', '%' . $keyword . '%')
                    ->whereOr('mrb_result', 'like', '%' . $keyword . '%');
                if ($matchingOrderIds !== []) {
                    $q->whereOr('order_id', 'in', $matchingOrderIds);
                }
            });
        }

        foreach (['date_from' => '>=', 'date_to' => '<='] as $field => $operator) {
            $value = trim((string) ($filters[$field] ?? ''));
            if ($value !== '') {
                $date = $this->requiredDate($value, '日期');
                $query->where('created_at', $operator, $operator === '>=' ? $date . ' 00:00:00' : $date . ' 23:59:59');
            }
        }

        $total = (clone $query)->count();
        $rows = $query->order('id', 'desc')->page($page, $pageSize)->select()->toArray();
        $this->attachMetadata($rows);

        return [$rows, $total];
    }

    public function submitMrb(array $data, int $operatorId): array
    {
        $id = $this->requiredId($data);
        Db::transaction(function () use ($id, $data, $operatorId): void {
            $ncr = $this->findNcr($id, true);
            if (!NcrState::canSubmitMrb((int) $ncr['status'])) {
                throw new BusinessException(4009, '当前 NCR 状态不能提交 MRB 评审');
            }
            $disposition = (int) ($data['disposition'] ?? 0);
            NcrState::assertDisposition($disposition);
            $mrbResult = $this->requiredText($data['mrb_result'] ?? null, 'MRB 评审结论', 255);
            $ownerId = (int) ($data['owner_id'] ?? 0) ?: (int) ($ncr['owner_id'] ?? 0) ?: $operatorId;
            $this->assertUser($ownerId, '处置责任人');
            Db::name('nonconformance')->where('id', $id)->update([
                'status' => NcrState::REVIEWING,
                'disposition' => $disposition,
                'mrb_result' => $mrbResult,
                'owner_id' => $ownerId,
                'close_date' => null,
                'remark' => $this->nullableText($data['remark'] ?? $ncr['remark'] ?? null, '备注', 255),
                'updated_by' => $operatorId,
            ]);
        });

        return $this->detail($id);
    }

    public function dispose(array $data, int $operatorId): array
    {
        $id = $this->requiredId($data);
        Db::transaction(function () use ($id, $data, $operatorId): void {
            $ncr = $this->findNcr($id, true);
            $currentStatus = (int) $ncr['status'];
            if (!NcrState::canDispose($currentStatus)) {
                throw new BusinessException(4009, '只有 MRB 评审中或已处置的 NCR 可以执行处置');
            }
            $close = $this->boolean($data['close'] ?? false);
            if ($currentStatus === NcrState::DISPOSED && !$close) {
                throw new BusinessException(4009, '该 NCR 已处置，请选择关闭 NCR');
            }

            $disposition = isset($data['disposition']) && $data['disposition'] !== ''
                ? (int) $data['disposition']
                : (int) ($ncr['disposition'] ?? 0);
            NcrState::assertDisposition($disposition);
            $mrbResult = $this->nullableText(
                $data['mrb_result'] ?? $ncr['mrb_result'] ?? null,
                'MRB 评审结论',
                255
            );
            if ($mrbResult === null) {
                throw new BusinessException(4009, '执行处置前必须完成 MRB 评审结论');
            }
            $ownerId = (int) ($data['owner_id'] ?? 0) ?: (int) ($ncr['owner_id'] ?? 0) ?: $operatorId;
            $this->assertUser($ownerId, '处置责任人');

            Db::name('nonconformance')->where('id', $id)->update([
                'status' => NcrState::disposalStatus($close),
                'disposition' => $disposition,
                'mrb_result' => $mrbResult,
                'owner_id' => $ownerId,
                'close_date' => $close ? date('Y-m-d') : null,
                'remark' => $this->nullableText($data['remark'] ?? $ncr['remark'] ?? null, '备注', 255),
                'updated_by' => $operatorId,
            ]);
        });

        return $this->detail($id);
    }

    private function detail(int $id): array
    {
        [$rows] = $this->list(['id' => $id], 1, 1);
        if ($rows === []) {
            throw new BusinessException(4004, 'NCR 不合格单不存在');
        }

        return $rows[0];
    }

    private function attachMetadata(array &$rows): void
    {
        if ($rows === []) {
            return;
        }
        $ncrIds = array_map(static fn (array $row): int => (int) $row['id'], $rows);
        $orderIds = $this->positiveIds(array_column($rows, 'order_id'));
        $lotIds = $this->positiveIds(array_column($rows, 'lot_id'));
        $userIds = $this->positiveIds(array_merge(
            array_column($rows, 'owner_id'),
            array_column($rows, 'created_by'),
            array_column($rows, 'updated_by')
        ));

        $orders = $orderIds === [] ? [] : Db::name('inspection_order')->whereIn('id', $orderIds)
            ->whereNull('deleted_at')
            ->field('id,order_no,inspection_type,work_order_no,product_id,material_id,lot_id,workshop,order_qty,status,result')
            ->select()->toArray();
        $orderMap = array_column($orders, null, 'id');
        foreach ($orders as $order) {
            if (!empty($order['lot_id'])) {
                $lotIds[] = (int) $order['lot_id'];
            }
        }
        $lotIds = $this->positiveIds($lotIds);
        $lots = $lotIds === [] ? [] : Db::name('incoming_lot')->whereIn('id', $lotIds)
            ->whereNull('deleted_at')->field('id,lot_no,supplier_id,material_id')->select()->toArray();
        $lotMap = array_column($lots, null, 'id');
        $productIds = $this->positiveIds(array_column($orders, 'product_id'));
        $products = $productIds === [] ? [] : Db::name('product')->whereIn('id', $productIds)
            ->whereNull('deleted_at')->field('id,product_code,product_name,unit')->select()->toArray();
        $productMap = array_column($products, null, 'id');

        $defects = $orderIds === [] ? [] : Db::name('defect_record')->whereIn('order_id', $orderIds)
            ->whereNull('deleted_at')->order('id')->select()->toArray();
        $defectCodeIds = $this->positiveIds(array_column($defects, 'defect_code_id'));
        $defectCodes = $defectCodeIds === [] ? [] : Db::name('defect_code')->whereIn('id', $defectCodeIds)
            ->field('id,defect_code,defect_name')->select()->toArray();
        $defectCodeMap = array_column($defectCodes, null, 'id');
        $userIds = $this->positiveIds(array_merge($userIds, array_column($defects, 'handler_id')));
        $users = $userIds === [] ? [] : Db::name('user')->whereIn('id', $userIds)
            ->whereNull('deleted_at')->field('id,username,real_name')->select()->toArray();
        $userMap = array_column($users, null, 'id');

        $defectMap = [];
        foreach ($defects as $defect) {
            $code = $defectCodeMap[(int) ($defect['defect_code_id'] ?? 0)] ?? [];
            $handler = $userMap[(int) ($defect['handler_id'] ?? 0)] ?? [];
            $defect['defect_code'] = $code['defect_code'] ?? null;
            $defect['defect_name'] = $code['defect_name'] ?? null;
            $defect['handler_name'] = $handler['real_name'] ?? ($handler['username'] ?? null);
            $defectMap[(int) $defect['order_id']][] = $defect;
        }

        $capas = Db::name('capa')->where('source_type', 'NCR')->whereIn('source_id', $ncrIds)
            ->whereNull('deleted_at')
            ->field('id,capa_no,source_id,action_type,due_date,complete_date,verify_result,status')
            ->order('id')->select()->toArray();
        $capaMap = [];
        foreach ($capas as $capa) {
            $capaMap[(int) $capa['source_id']][] = $capa;
        }

        foreach ($rows as &$row) {
            $order = $orderMap[(int) ($row['order_id'] ?? 0)] ?? [];
            $lot = $lotMap[(int) (($row['lot_id'] ?? 0) ?: ($order['lot_id'] ?? 0))] ?? [];
            $product = $productMap[(int) ($order['product_id'] ?? 0)] ?? [];
            $owner = $userMap[(int) ($row['owner_id'] ?? 0)] ?? [];
            $creator = $userMap[(int) ($row['created_by'] ?? 0)] ?? [];
            $updater = $userMap[(int) ($row['updated_by'] ?? 0)] ?? [];

            $row['inspection_order_no'] = $order['order_no'] ?? null;
            $row['inspection_type'] = $order['inspection_type'] ?? null;
            $row['work_order_no'] = $order['work_order_no'] ?? null;
            $row['workshop'] = $order['workshop'] ?? null;
            $row['inspection_order_qty'] = $order['order_qty'] ?? null;
            $row['inspection_result'] = $order['result'] ?? null;
            $row['inspection_status'] = $order['status'] ?? null;
            $row['lot_no'] = $lot['lot_no'] ?? null;
            $row['product_code'] = $product['product_code'] ?? null;
            $row['product_name'] = $product['product_name'] ?? null;
            $row['unit'] = $product['unit'] ?? null;
            $row['owner_name'] = $owner['real_name'] ?? ($owner['username'] ?? null);
            $row['creator_name'] = $creator['real_name'] ?? ($creator['username'] ?? null);
            $row['updater_name'] = $updater['real_name'] ?? ($updater['username'] ?? null);
            $row['status_name'] = self::STATUS_NAMES[(int) $row['status']] ?? '未知';
            $row['disposition_name'] = isset($row['disposition']) && $row['disposition'] !== null
                ? (self::DISPOSITION_NAMES[(int) $row['disposition']] ?? null)
                : null;
            $row['defects'] = $defectMap[(int) ($row['order_id'] ?? 0)] ?? [];
            $row['capas'] = $capaMap[(int) $row['id']] ?? [];
            $row['can_submit_mrb'] = NcrState::canSubmitMrb((int) $row['status']);
            $row['can_dispose'] = NcrState::canDispose((int) $row['status']);
            $row['next_action'] = $this->nextAction((int) $row['status']);
        }
    }

    private function nextAction(int $status): string
    {
        return match ($status) {
            NcrState::PENDING => 'MRB_REVIEW',
            NcrState::REVIEWING => 'DISPOSE',
            NcrState::DISPOSED => 'CLOSE',
            default => 'CLOSED',
        };
    }

    private function findNcr(int $id, bool $lock = false): array
    {
        $query = Db::name('nonconformance')->where('id', $id)->whereNull('deleted_at');
        if ($lock) {
            $query->lock(true);
        }
        $row = $query->find();
        if (!$row) {
            throw new BusinessException(4004, 'NCR 不合格单不存在');
        }

        return $row;
    }

    private function assertUser(int $id, string $label): void
    {
        if (!Db::name('user')->where('id', $id)->where('status', 1)->whereNull('deleted_at')->find()) {
            throw new BusinessException(422, $label . '不存在或已停用');
        }
    }

    private function requiredId(array $data): int
    {
        $id = (int) ($data['id'] ?? $data['ncr_id'] ?? 0);
        if ($id <= 0) {
            throw new BusinessException(422, 'NCR ID 不能为空');
        }

        return $id;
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

    private function boolean(mixed $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    private function positiveIds(array $values): array
    {
        return array_values(array_unique(array_filter(array_map(
            static fn (mixed $value): int => (int) $value,
            $values
        ))));
    }
}
