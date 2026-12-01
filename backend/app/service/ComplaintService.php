<?php

namespace app\service;

use app\exception\BusinessException;
use DateTimeImmutable;
use think\facade\Db;

class ComplaintService
{
    private const STATUS_NAMES = [
        ComplaintState::PENDING => '待处理',
        ComplaintState::PROCESSING => '处理中',
        ComplaintState::REPLIED => '已回复',
        ComplaintState::CLOSED => '已关闭',
    ];

    private const LEVEL_NAMES = [1 => '一般', 2 => '重要', 3 => '重大'];

    public function list(array $filters, int $page, int $pageSize): array
    {
        $query = Db::name('complaint')->whereNull('deleted_at');
        foreach (['id', 'customer_id', 'product_id', 'level', 'need_8d', 'handler_id', 'status'] as $field) {
            if (isset($filters[$field]) && $filters[$field] !== '') {
                $query->where($field, (int) $filters[$field]);
            }
        }
        $keyword = trim((string) ($filters['keyword'] ?? ''));
        if ($keyword !== '') {
            $query->where(function ($q) use ($keyword): void {
                $q->whereLike('complaint_no', '%' . $keyword . '%')
                    ->whereOr('description', 'like', '%' . $keyword . '%')
                    ->whereOr('remark', 'like', '%' . $keyword . '%')
                    ->whereOr('reply_content', 'like', '%' . $keyword . '%');
            });
        }
        foreach (['date_from' => '>=', 'date_to' => '<='] as $field => $operator) {
            $value = trim((string) ($filters[$field] ?? ''));
            if ($value !== '') {
                $date = $this->requiredDate($value, '投诉日期');
                $query->where('complaint_date', $operator, $date);
            }
        }

        $total = (clone $query)->count();
        $rows = $query->order('id', 'desc')->page($page, $pageSize)->select()->toArray();
        $this->attachMetadata($rows);

        return [$rows, $total];
    }

    public function save(array $data, int $operatorId): array
    {
        $id = Db::transaction(fn (): int => $this->saveLocked($data, $operatorId));

        return $this->detail($id);
    }

    private function saveLocked(array $data, int $operatorId): int
    {
        $id = (int) ($data['id'] ?? 0);
        $existing = $id > 0 ? $this->findComplaint($id, true) : null;
        if ($existing !== null && !ComplaintState::canEdit((int) $existing['status'])) {
            throw new BusinessException(4009, '已回复或已关闭的客诉不能修改登记信息');
        }

        $customerId = (int) ($data['customer_id'] ?? $existing['customer_id'] ?? 0);
        $this->assertActiveMaster('customer', $customerId, '客户');
        $productId = (int) ($data['product_id'] ?? $existing['product_id'] ?? 0) ?: null;
        if ($productId !== null) {
            $this->assertActiveMaster('product', $productId, '产品');
        }
        $handlerId = (int) ($data['handler_id'] ?? $existing['handler_id'] ?? 0) ?: $operatorId;
        $this->assertActiveUser($handlerId, '客诉处理人');
        $complaintDate = $this->requiredDate(
            trim((string) ($data['complaint_date'] ?? $existing['complaint_date'] ?? date('Y-m-d'))),
            '投诉日期'
        );
        $level = (int) ($data['level'] ?? $existing['level'] ?? 1);
        if (!isset(self::LEVEL_NAMES[$level])) {
            throw new BusinessException(422, '客诉级别只能为一般、重要或重大');
        }
        $qtyAffected = $this->decimal($data['qty_affected'] ?? $existing['qty_affected'] ?? '0', '影响数量');
        $need8d = $this->bit($data['need_8d'] ?? $existing['need_8d'] ?? 0);

        if ($existing !== null && (int) $existing['need_8d'] === 1 && $need8d === 0) {
            $hasReport = Db::name('8d_report')->where('complaint_id', $id)->whereNull('deleted_at')->find();
            if ($hasReport) {
                throw new BusinessException(4009, '已生成 8D 报告的客诉不能取消 8D 要求');
            }
        }

        $values = [
            'customer_id' => $customerId,
            'product_id' => $productId,
            'complaint_date' => $complaintDate,
            'level' => $level,
            'source' => $this->nullableText($data['source'] ?? $existing['source'] ?? null, '客诉来源', 32),
            'description' => $this->nullableText($data['description'] ?? $existing['description'] ?? null, '投诉内容', 1000),
            'qty_affected' => $qtyAffected,
            'need_8d' => $need8d,
            'handler_id' => $handlerId,
            'remark' => $this->nullableText($data['remark'] ?? $existing['remark'] ?? null, '备注', 255),
            'updated_by' => $operatorId,
        ];

        if ($existing === null) {
            $values['complaint_no'] = (new CodeRuleService())->next('COMPLAINT');
            $values['status'] = ComplaintState::PENDING;
            $values['created_by'] = $operatorId;
            $id = (int) Db::name('complaint')->insertGetId($values);
        } else {
            Db::name('complaint')->where('id', $id)->update($values);
        }
        if ($need8d === 1) {
            $complaint = $this->findComplaint($id, true);
            (new EightDService())->ensureDraftForComplaint($complaint, $operatorId);
            if ((int) $complaint['status'] === ComplaintState::PENDING) {
                Db::name('complaint')->where('id', $id)->update([
                    'status' => ComplaintState::PROCESSING,
                    'updated_by' => $operatorId,
                ]);
            }
        }

        return $id;
    }

    public function reply(array $data, int $operatorId): array
    {
        $id = (int) ($data['id'] ?? 0);
        if ($id <= 0) {
            throw new BusinessException(422, '客诉 ID 不能为空');
        }
        $reply = $this->requiredText($data['reply'] ?? null, '客诉回复内容', 255);
        $close = $this->boolean($data['close'] ?? false);

        Db::transaction(function () use ($id, $reply, $close, $operatorId): void {
            $complaint = $this->findComplaint($id, true);
            if (!ComplaintState::canReply((int) $complaint['status'])) {
                throw new BusinessException(4009, '已关闭的客诉不能重复回复');
            }
            if ($close) {
                $report = (int) $complaint['need_8d'] === 1
                    ? Db::name('8d_report')->where('complaint_id', $id)->whereNull('deleted_at')->find()
                    : null;
                $reportStatus = $report ? (int) $report['status'] : null;
                if (!ComplaintState::canClose((int) $complaint['need_8d'] === 1, $reportStatus)) {
                    throw new BusinessException(4009, '需要 8D 的客诉必须在 8D 关闭后才能关闭');
                }
            }
            Db::name('complaint')->where('id', $id)->update([
                'reply_content' => $reply,
                'status' => ComplaintState::replyStatus($close),
                'close_date' => $close ? date('Y-m-d') : null,
                'updated_by' => $operatorId,
            ]);
        });

        return $this->detail($id);
    }

    private function detail(int $id): array
    {
        [$rows] = $this->list(['id' => $id], 1, 1);
        if ($rows === []) {
            throw new BusinessException(4004, '客诉不存在');
        }

        return $rows[0];
    }

    private function attachMetadata(array &$rows): void
    {
        if ($rows === []) {
            return;
        }
        $complaintIds = array_map(static fn (array $row): int => (int) $row['id'], $rows);
        $customerIds = $this->positiveIds(array_column($rows, 'customer_id'));
        $productIds = $this->positiveIds(array_column($rows, 'product_id'));
        $userIds = $this->positiveIds(array_merge(
            array_column($rows, 'handler_id'),
            array_column($rows, 'created_by'),
            array_column($rows, 'updated_by')
        ));
        $customers = $customerIds === [] ? [] : Db::name('customer')->whereIn('id', $customerIds)
            ->field('id,customer_code,customer_name')->select()->toArray();
        $customerMap = array_column($customers, null, 'id');
        $products = $productIds === [] ? [] : Db::name('product')->whereIn('id', $productIds)
            ->field('id,product_code,product_name')->select()->toArray();
        $productMap = array_column($products, null, 'id');
        $users = $userIds === [] ? [] : Db::name('user')->whereIn('id', $userIds)
            ->field('id,username,real_name')->select()->toArray();
        $userMap = array_column($users, null, 'id');
        $reports = Db::name('8d_report')->whereIn('complaint_id', $complaintIds)
            ->whereNull('deleted_at')->field('id,report_no,complaint_id,status,owner_id,due_date')->select()->toArray();
        $reportMap = array_column($reports, null, 'complaint_id');
        $capas = Db::name('capa')->where('source_type', 'COMPLAINT')->whereIn('source_id', $complaintIds)
            ->whereNull('deleted_at')->field('id,capa_no,source_id,status,due_date,verify_result')->order('id')->select()->toArray();
        $capaMap = [];
        foreach ($capas as $capa) {
            $capaMap[(int) $capa['source_id']][] = $capa;
        }

        foreach ($rows as &$row) {
            $customer = $customerMap[(int) $row['customer_id']] ?? [];
            $product = $productMap[(int) ($row['product_id'] ?? 0)] ?? [];
            $handler = $userMap[(int) ($row['handler_id'] ?? 0)] ?? [];
            $report = $reportMap[(int) $row['id']] ?? null;
            $row['customer_name'] = $customer['customer_name'] ?? null;
            $row['customer_code'] = $customer['customer_code'] ?? null;
            $row['product_name'] = $product['product_name'] ?? null;
            $row['handler_name'] = $handler['real_name'] ?? ($handler['username'] ?? null);
            $row['status_name'] = self::STATUS_NAMES[(int) $row['status']] ?? '未知';
            $row['level_name'] = self::LEVEL_NAMES[(int) $row['level']] ?? '未知';
            $row['has_8d'] = $report !== null;
            $row['report_id'] = $report['id'] ?? null;
            $row['report_no'] = $report['report_no'] ?? null;
            $row['report_status'] = $report['status'] ?? null;
            $row['capas'] = $capaMap[(int) $row['id']] ?? [];
            $row['can_edit'] = ComplaintState::canEdit((int) $row['status']);
            $row['can_reply'] = ComplaintState::canReply((int) $row['status']);
            $row['next_action'] = match ((int) $row['status']) {
                ComplaintState::PENDING => 'START_PROCESSING',
                ComplaintState::PROCESSING => 'REPLY',
                ComplaintState::REPLIED => 'CLOSE',
                default => 'CLOSED',
            };
        }
    }

    private function findComplaint(int $id, bool $lock = false): array
    {
        $query = Db::name('complaint')->where('id', $id)->whereNull('deleted_at');
        if ($lock) {
            $query->lock(true);
        }
        $row = $query->find();
        if (!$row) {
            throw new BusinessException(4004, '客诉不存在');
        }

        return $row;
    }

    private function assertActiveMaster(string $table, int $id, string $label): void
    {
        $row = Db::name($table)->where('id', $id)->where('status', 1)->whereNull('deleted_at')->find();
        if (!$row) {
            throw new BusinessException(422, $label . '不存在或已停用');
        }
    }

    private function assertActiveUser(int $id, string $label): void
    {
        if (!Db::name('user')->where('id', $id)->where('status', 1)->whereNull('deleted_at')->find()) {
            throw new BusinessException(422, $label . '不存在或已停用');
        }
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

    private function decimal(mixed $value, string $label): string
    {
        $text = trim((string) ($value ?? '0'));
        if (!preg_match('/^\d{1,14}(?:\.\d{1,4})?$/', $text)) {
            throw new BusinessException(422, $label . '必须为最多14位整数、4位小数的非负数');
        }

        return $text;
    }

    private function bit(mixed $value): int
    {
        return $this->boolean($value) ? 1 : 0;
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
