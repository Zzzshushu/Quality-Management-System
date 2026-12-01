<?php

namespace app\service;

use app\exception\BusinessException;
use DateTimeImmutable;
use think\facade\Db;

class EightDService
{
    private const STATUS_NAMES = [
        EightDState::IN_PROGRESS => '进行中',
        EightDState::REVIEWING => '待审核',
        EightDState::CLOSED => '已关闭',
    ];

    public function list(array $filters, int $page, int $pageSize): array
    {
        $query = Db::name('8d_report')->whereNull('deleted_at');
        foreach (['id', 'complaint_id', 'owner_id', 'status'] as $field) {
            if (isset($filters[$field]) && $filters[$field] !== '') {
                $query->where($field, (int) $filters[$field]);
            }
        }
        $keyword = trim((string) ($filters['keyword'] ?? ''));
        if ($keyword !== '') {
            $query->where(function ($q) use ($keyword): void {
                $q->whereLike('report_no', '%' . $keyword . '%')
                    ->whereOr('d1_team', 'like', '%' . $keyword . '%')
                    ->whereOr('d2_problem', 'like', '%' . $keyword . '%')
                    ->whereOr('d4_root_cause', 'like', '%' . $keyword . '%')
                    ->whereOr('d5_corrective', 'like', '%' . $keyword . '%');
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

    public function ensureDraftForComplaint(array $complaint, int $operatorId): int
    {
        $existing = Db::name('8d_report')->where('complaint_id', (int) $complaint['id'])
            ->whereNull('deleted_at')->find();
        if ($existing) {
            return (int) $existing['id'];
        }
        return (int) Db::name('8d_report')->insertGetId([
            'report_no' => (new CodeRuleService())->next('8D'),
            'complaint_id' => (int) $complaint['id'],
            'd2_problem' => $complaint['description'] ?? null,
            'owner_id' => (int) ($complaint['handler_id'] ?? 0) ?: $operatorId,
            'status' => EightDState::IN_PROGRESS,
            'created_by' => $operatorId,
            'updated_by' => $operatorId,
        ]);
    }

    public function save(array $data, int $operatorId): array
    {
        $id = Db::transaction(fn (): int => $this->saveLocked($data, $operatorId));
        return $this->detail($id);
    }

    private function saveLocked(array $data, int $operatorId): int
    {
        $id = (int) ($data['id'] ?? 0);
        $existing = $id > 0 ? $this->findReport($id, true) : null;
        if ($existing !== null && !EightDState::canSave((int) $existing['status'])) {
            throw new BusinessException(4009, '已关闭的 8D 报告不能修改');
        }

        $complaintId = (int) ($data['complaint_id'] ?? $existing['complaint_id'] ?? 0) ?: null;
        if ($complaintId !== null) {
            $this->assertComplaint($complaintId);
        }
        $ownerId = (int) ($data['owner_id'] ?? $existing['owner_id'] ?? 0) ?: $operatorId;
        $this->assertActiveUser($ownerId, '8D 负责人');
        $dueDate = $this->nullableDate($data['due_date'] ?? $existing['due_date'] ?? null, '提交期限');
        $values = [
            'complaint_id' => $complaintId,
            'd1_team' => $this->nullableText($data['d1_team'] ?? $existing['d1_team'] ?? null, 'D1 小组成员', 500),
            'd2_problem' => $this->nullableText($data['d2_problem'] ?? $existing['d2_problem'] ?? null, 'D2 问题描述', 20000),
            'd3_containment' => $this->nullableText($data['d3_containment'] ?? $existing['d3_containment'] ?? null, 'D3 临时遏制', 20000),
            'd4_root_cause' => $this->nullableText($data['d4_root_cause'] ?? $existing['d4_root_cause'] ?? null, 'D4 根本原因', 20000),
            'd5_corrective' => $this->nullableText($data['d5_corrective'] ?? $existing['d5_corrective'] ?? null, 'D5 纠正措施', 20000),
            'd6_implement' => $this->nullableText($data['d6_implement'] ?? $existing['d6_implement'] ?? null, 'D6 实施验证', 20000),
            'd7_prevent' => $this->nullableText($data['d7_prevent'] ?? $existing['d7_prevent'] ?? null, 'D7 预防再发', 20000),
            'd8_close' => $this->nullableText($data['d8_close'] ?? $existing['d8_close'] ?? null, 'D8 关闭确认', 20000),
            'owner_id' => $ownerId,
            'due_date' => $dueDate,
            'updated_by' => $operatorId,
        ];

        if ($existing === null) {
            $values['report_no'] = (new CodeRuleService())->next('8D');
            $values['status'] = EightDState::IN_PROGRESS;
            $values['created_by'] = $operatorId;
            $id = (int) Db::name('8d_report')->insertGetId($values);
        } else {
            Db::name('8d_report')->where('id', $id)->update($values);
        }

        return $id;
    }

    public function submit(array $data, int $operatorId): array
    {
        $id = (int) ($data['id'] ?? 0);
        if ($id <= 0) {
            throw new BusinessException(422, '8D 报告 ID 不能为空');
        }
        $target = (int) ($data['target_status'] ?? $data['status'] ?? 0);
        if (!in_array($target, [EightDState::REVIEWING, EightDState::CLOSED], true)) {
            throw new BusinessException(422, '8D 目标状态只能为待审核或已关闭');
        }
        Db::transaction(function () use ($id, $target, $operatorId): void {
            $report = $this->findReport($id, true);
            if (!EightDState::canSubmit((int) $report['status'], $target)) {
                throw new BusinessException(4009, '当前 8D 状态不能执行该流转');
            }
            $missing = EightDState::requiredFields($target, $report);
            if ($missing !== []) {
                throw new BusinessException(4009, '请先完成 ' . implode('、', $missing));
            }
            Db::name('8d_report')->where('id', $id)->update([
                'status' => $target,
                'updated_by' => $operatorId,
            ]);
        });

        return $this->detail($id);
    }

    private function detail(int $id): array
    {
        [$rows] = $this->list(['id' => $id], 1, 1);
        if ($rows === []) {
            throw new BusinessException(4004, '8D 报告不存在');
        }

        return $rows[0];
    }

    private function attachMetadata(array &$rows): void
    {
        if ($rows === []) {
            return;
        }
        $reportIds = array_map(static fn (array $row): int => (int) $row['id'], $rows);
        $complaintIds = $this->positiveIds(array_column($rows, 'complaint_id'));
        $complaints = $complaintIds === [] ? [] : Db::name('complaint')->whereIn('id', $complaintIds)
            ->whereNull('deleted_at')->field('id,complaint_no,customer_id,product_id,description,status')->select()->toArray();
        $complaintMap = array_column($complaints, null, 'id');
        $customerIds = $this->positiveIds(array_column($complaints, 'customer_id'));
        $productIds = $this->positiveIds(array_column($complaints, 'product_id'));
        $userIds = $this->positiveIds(array_merge(
            array_column($rows, 'owner_id'),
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
        $capas = Db::name('capa')->where('source_type', '8D')->whereIn('source_id', $reportIds)
            ->whereNull('deleted_at')->field('id,capa_no,source_id,status,due_date,verify_result')->order('id')->select()->toArray();
        $capaMap = [];
        foreach ($capas as $capa) {
            $capaMap[(int) $capa['source_id']][] = $capa;
        }

        foreach ($rows as &$row) {
            $complaint = $complaintMap[(int) ($row['complaint_id'] ?? 0)] ?? [];
            $customer = $customerMap[(int) ($complaint['customer_id'] ?? 0)] ?? [];
            $product = $productMap[(int) ($complaint['product_id'] ?? 0)] ?? [];
            $owner = $userMap[(int) ($row['owner_id'] ?? 0)] ?? [];
            $row['complaint_no'] = $complaint['complaint_no'] ?? null;
            $row['customer_name'] = $customer['customer_name'] ?? null;
            $row['product_name'] = $product['product_name'] ?? null;
            $row['owner_name'] = $owner['real_name'] ?? ($owner['username'] ?? null);
            $row['status_name'] = self::STATUS_NAMES[(int) $row['status']] ?? '未知';
            $row['capas'] = $capaMap[(int) $row['id']] ?? [];
            $row['can_save'] = EightDState::canSave((int) $row['status']);
            $row['can_submit_review'] = (int) $row['status'] === EightDState::IN_PROGRESS;
            $row['can_close'] = (int) $row['status'] === EightDState::REVIEWING;
            $row['next_action'] = (int) $row['status'] === EightDState::IN_PROGRESS
                ? 'SUBMIT_REVIEW'
                : ((int) $row['status'] === EightDState::REVIEWING ? 'CLOSE' : 'CLOSED');
        }
    }

    private function findReport(int $id, bool $lock = false): array
    {
        $query = Db::name('8d_report')->where('id', $id)->whereNull('deleted_at');
        if ($lock) {
            $query->lock(true);
        }
        $row = $query->find();
        if (!$row) {
            throw new BusinessException(4004, '8D 报告不存在');
        }

        return $row;
    }

    private function assertComplaint(int $id): void
    {
        if (!Db::name('complaint')->where('id', $id)->whereNull('deleted_at')->find()) {
            throw new BusinessException(422, '关联客诉不存在');
        }
    }

    private function assertActiveUser(int $id, string $label): void
    {
        if (!Db::name('user')->where('id', $id)->where('status', 1)->whereNull('deleted_at')->find()) {
            throw new BusinessException(422, $label . '不存在或已停用');
        }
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

    private function requiredDate(string $value, string $label): string
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if (!$date || $date->format('Y-m-d') !== $value) {
            throw new BusinessException(422, $label . '格式必须为 YYYY-MM-DD');
        }

        return $value;
    }

    private function positiveIds(array $values): array
    {
        return array_values(array_unique(array_filter(array_map(
            static fn (mixed $value): int => (int) $value,
            $values
        ))));
    }
}
