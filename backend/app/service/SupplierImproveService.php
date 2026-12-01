<?php

namespace app\service;

use app\exception\BusinessException;
use app\model\SupplierImprove;
use think\facade\Db;

class SupplierImproveService
{
    private const STATUS_NAMES = [
        SupplierQualityState::IMPROVE_PENDING_REPLY => '待回复',
        SupplierQualityState::IMPROVE_PENDING_VERIFY => '待验证',
        SupplierQualityState::IMPROVE_CLOSED => '已关闭',
    ];

    private const VERIFY_NAMES = [
        SupplierQualityState::VERIFY_EFFECTIVE => '有效',
        SupplierQualityState::VERIFY_INVALID => '无效',
        SupplierQualityState::VERIFY_PENDING => '待验证',
    ];

    public function list(array $filters, int $page, int $pageSize): array
    {
        $query = SupplierImprove::whereNull('deleted_at');
        foreach (['id', 'supplier_id', 'source_id'] as $field) {
            if (isset($filters[$field]) && $filters[$field] !== '') {
                $query->where($field, (int) $filters[$field]);
            }
        }
        foreach (['status', 'verify_result'] as $field) {
            if (isset($filters[$field]) && $filters[$field] !== '') {
                $value = (int) $filters[$field];
                if (!array_key_exists($value, $field === 'status' ? self::STATUS_NAMES : self::VERIFY_NAMES)) {
                    throw new BusinessException(422, $field === 'status' ? '整改状态不正确' : '验证状态不正确');
                }
                $query->where($field, $value);
            }
        }
        $sourceType = strtoupper(trim((string) ($filters['source_type'] ?? '')));
        if ($sourceType !== '') {
            if (!$this->validSourceType($sourceType)) {
                throw new BusinessException(422, '整改来源只能为来料不良、客诉或考核');
            }
            $query->where('source_type', $sourceType);
        }
        $keyword = trim((string) ($filters['keyword'] ?? ''));
        if ($keyword !== '') {
            $query->where(function ($q) use ($keyword): void {
                $q->whereLike('improve_no', '%' . $keyword . '%')
                    ->whereOr('problem', 'like', '%' . $keyword . '%')
                    ->whereOr('require_desc', 'like', '%' . $keyword . '%')
                    ->whereOr('reply_content', 'like', '%' . $keyword . '%');
            });
        }

        $total = (clone $query)->count();
        $rows = $query->order('id', 'desc')->page($page, $pageSize)->select()->toArray();
        $this->attachMetadata($rows);

        return [$rows, $total];
    }

    public function save(array $data, int $operatorId): array
    {
        $id = (int) ($data['id'] ?? 0);
        $action = strtolower(trim((string) ($data['action'] ?? '')));
        if ($action === '') {
            if ($id < 1) {
                $action = 'create';
            } elseif (array_key_exists('verify_result', $data)) {
                $action = 'verify';
            } else {
                $action = 'reply';
            }
        }

        if ($action === 'create') {
            return $this->create($data, $operatorId);
        }
        if (!in_array($action, ['reply', 'verify'], true)) {
            throw new BusinessException(422, '整改操作只能为新增、回复或验证');
        }
        return Db::transaction(fn (): array => $this->applyTransition($id, $action, $data, $operatorId));
    }

    private function applyTransition(int $id, string $action, array $data, int $operatorId): array
    {
        $existing = SupplierImprove::where('id', $id)->whereNull('deleted_at')->lock(true)->find();
        if (!$existing) {
            throw new BusinessException(4004, '供应商整改记录不存在');
        }

        if ($action === 'reply') {
            if (!SupplierQualityState::canReply((int) $existing->status)) {
                throw new BusinessException(4009, '只有待回复的整改单可以提交供应商回复');
            }
            $reply = trim((string) ($data['reply_content'] ?? ''));
            if ($reply === '' || mb_strlen($reply) > 20000) {
                throw new BusinessException(422, '供应商回复不能为空且不能超过 20000 字');
            }
            SupplierImprove::where('id', $id)->update([
                'reply_content' => $reply,
                'verify_result' => SupplierQualityState::VERIFY_PENDING,
                'status' => SupplierQualityState::IMPROVE_PENDING_VERIFY,
                'updated_by' => $operatorId,
            ]);

            return $this->detail($id);
        }

        if (!SupplierQualityState::canVerify((int) $existing->status)) {
            throw new BusinessException(4009, '只有待验证的整改单可以执行效果验证');
        }
        $verifyResult = (int) ($data['verify_result'] ?? 0);
        if (
            !in_array($verifyResult, [
            SupplierQualityState::VERIFY_EFFECTIVE,
            SupplierQualityState::VERIFY_INVALID,
            ], true)
        ) {
            throw new BusinessException(422, '整改验证结果只能为有效或无效');
        }
        if ($verifyResult === SupplierQualityState::VERIFY_EFFECTIVE) {
            SupplierImprove::where('id', $id)->update([
                'verify_result' => $verifyResult,
                'status' => SupplierQualityState::IMPROVE_CLOSED,
                'close_date' => date('Y-m-d'),
                'updated_by' => $operatorId,
            ]);
        } else {
            SupplierImprove::where('id', $id)->update([
                'verify_result' => $verifyResult,
                'status' => SupplierQualityState::IMPROVE_PENDING_REPLY,
                'close_date' => null,
                'updated_by' => $operatorId,
            ]);
        }

        return $this->detail($id);
    }

    private function create(array $data, int $operatorId): array
    {
        $supplierId = (int) ($data['supplier_id'] ?? 0);
        if ($supplierId < 1 || !Db::name('supplier')->where('id', $supplierId)->whereNull('deleted_at')->find()) {
            throw new BusinessException(422, '供应商不存在');
        }
        $sourceType = strtoupper(trim((string) ($data['source_type'] ?? '')));
        if ($sourceType === '') {
            throw new BusinessException(422, '请选择整改来源');
        }
        if (!$this->validSourceType($sourceType)) {
            throw new BusinessException(422, '整改来源只能为来料不良、客诉或考核');
        }
        $sourceId = (int) ($data['source_id'] ?? 0) ?: null;
        if ($sourceId !== null && !$this->sourceExists($sourceType, $sourceId)) {
            throw new BusinessException(422, '整改来源记录不存在');
        }
        if (
            $sourceId !== null && Db::name('supplier_improve')
            ->where('source_type', $sourceType)->where('source_id', $sourceId)
            ->whereNull('deleted_at')->find()
        ) {
            throw new BusinessException(422, '该来源记录已存在有效整改单');
        }
        $problem = trim((string) ($data['problem'] ?? ''));
        if ($problem === '' || mb_strlen($problem) > 500) {
            throw new BusinessException(422, '问题描述不能为空且不能超过 500 字');
        }
        $requireDesc = trim((string) ($data['require_desc'] ?? ''));
        if ($requireDesc === '' || mb_strlen($requireDesc) > 500) {
            throw new BusinessException(422, '整改要求不能为空且不能超过 500 字');
        }
        $deadline = null;
        if (trim((string) ($data['deadline'] ?? '')) !== '') {
            $deadline = $this->date($data['deadline'], '截止日期');
        }
        $improveNo = trim((string) ($data['improve_no'] ?? ''));
        if ($improveNo === '') {
            $improveNo = (new CodeRuleService())->next('IMPROVE');
        }
        if (strlen($improveNo) > 64 || !preg_match('/^[A-Za-z0-9_.-]+$/', $improveNo)) {
            throw new BusinessException(422, '整改单号格式不正确');
        }
        if (Db::name('supplier_improve')->where('improve_no', $improveNo)->find()) {
            throw new BusinessException(422, '整改单号已存在');
        }

        $id = (int) SupplierImprove::create([
            'improve_no' => $improveNo,
            'supplier_id' => $supplierId,
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'problem' => $problem,
            'require_desc' => $requireDesc,
            'deadline' => $deadline,
            'reply_content' => null,
            'verify_result' => SupplierQualityState::VERIFY_PENDING,
            'status' => SupplierQualityState::IMPROVE_PENDING_REPLY,
            'close_date' => null,
            'created_by' => $operatorId,
            'updated_by' => $operatorId,
        ])->getKey();

        return $this->detail($id);
    }

    private function detail(int $id): array
    {
        [$rows] = $this->list(['id' => $id], 1, 1);
        if ($rows === []) {
            throw new BusinessException(4004, '供应商整改记录不存在');
        }

        return $rows[0];
    }

    private function attachMetadata(array &$rows): void
    {
        if ($rows === []) {
            return;
        }
        $supplierIds = array_values(array_unique(array_filter(array_map(
            static fn (array $row): int => (int) ($row['supplier_id'] ?? 0),
            $rows
        ))));
        $suppliers = $supplierIds === [] ? [] : Db::name('supplier')->whereIn('id', $supplierIds)
            ->whereNull('deleted_at')->field('id,supplier_code,supplier_name')->select()->toArray();
        $supplierMap = array_column($suppliers, null, 'id');

        $sourceIds = [
            SupplierQualityState::SOURCE_INCOMING => [],
            SupplierQualityState::SOURCE_COMPLAINT => [],
            SupplierQualityState::SOURCE_ASSESS => [],
        ];
        foreach ($rows as $row) {
            $type = strtoupper((string) ($row['source_type'] ?? ''));
            $sourceId = (int) ($row['source_id'] ?? 0);
            if (isset($sourceIds[$type]) && $sourceId > 0) {
                $sourceIds[$type][] = $sourceId;
            }
        }
        $sourceMaps = [];
        if ($sourceIds[SupplierQualityState::SOURCE_INCOMING] !== []) {
            $sourceMaps[SupplierQualityState::SOURCE_INCOMING] = array_column(
                Db::name('incoming_lot')->whereIn('id', array_unique($sourceIds[SupplierQualityState::SOURCE_INCOMING]))
                    ->field('id,lot_no')->select()->toArray(),
                'lot_no',
                'id'
            );
        }
        if ($sourceIds[SupplierQualityState::SOURCE_COMPLAINT] !== []) {
            $sourceMaps[SupplierQualityState::SOURCE_COMPLAINT] = array_column(
                Db::name('complaint')->whereIn('id', array_unique($sourceIds[SupplierQualityState::SOURCE_COMPLAINT]))
                    ->field('id,complaint_no')->select()->toArray(),
                'complaint_no',
                'id'
            );
        }
        if ($sourceIds[SupplierQualityState::SOURCE_ASSESS] !== []) {
            $sourceMaps[SupplierQualityState::SOURCE_ASSESS] = array_column(
                Db::name('supplier_assess')->whereIn('id', array_unique($sourceIds[SupplierQualityState::SOURCE_ASSESS]))
                    ->field('id,assess_no')->select()->toArray(),
                'assess_no',
                'id'
            );
        }

        $today = new \DateTimeImmutable(date('Y-m-d'));
        foreach ($rows as &$row) {
            $supplier = $supplierMap[(int) $row['supplier_id']] ?? [];
            $status = (int) $row['status'];
            $sourceType = strtoupper((string) ($row['source_type'] ?? ''));
            $sourceId = (int) ($row['source_id'] ?? 0);
            $deadline = $row['deadline'] ?? null;
            $daysRemaining = null;
            $deadlineStatus = 'UNSCHEDULED';
            if ($status === SupplierQualityState::IMPROVE_CLOSED) {
                $deadlineStatus = 'CLOSED';
            } elseif ($deadline) {
                $daysRemaining = (int) $today->diff(new \DateTimeImmutable((string) $deadline))->format('%r%a');
                $deadlineStatus = $daysRemaining < 0 ? 'OVERDUE' : ($daysRemaining <= 7 ? 'DUE_SOON' : 'NORMAL');
            }

            $row['supplier_code'] = $supplier['supplier_code'] ?? null;
            $row['supplier_name'] = $supplier['supplier_name'] ?? null;
            $row['source_type_label'] = SupplierQualityState::sourceTypeLabel($sourceType);
            $row['source_no'] = $sourceMaps[$sourceType][$sourceId] ?? null;
            $row['status_name'] = self::STATUS_NAMES[$status] ?? '未知';
            $row['verify_name'] = self::VERIFY_NAMES[(int) ($row['verify_result'] ?? 0)] ?? null;
            $row['deadline_status'] = $deadlineStatus;
            $row['days_remaining'] = $daysRemaining;
            $row['is_overdue'] = $deadlineStatus === 'OVERDUE';
            $row['can_reply'] = SupplierQualityState::canReply($status);
            $row['can_verify'] = SupplierQualityState::canVerify($status);
            $row['next_action'] = $status === SupplierQualityState::IMPROVE_CLOSED
                ? 'CLOSED'
                : ($row['can_reply'] ? 'REPLY' : 'VERIFY');
        }
    }

    private function validSourceType(string $sourceType): bool
    {
        return in_array(strtoupper($sourceType), [
            SupplierQualityState::SOURCE_INCOMING,
            SupplierQualityState::SOURCE_COMPLAINT,
            SupplierQualityState::SOURCE_ASSESS,
        ], true);
    }

    private function sourceExists(string $sourceType, int $sourceId): bool
    {
        $table = [
            SupplierQualityState::SOURCE_INCOMING => 'incoming_lot',
            SupplierQualityState::SOURCE_COMPLAINT => 'complaint',
            SupplierQualityState::SOURCE_ASSESS => 'supplier_assess',
        ][$sourceType] ?? null;
        if ($table === null) {
            return false;
        }

        return (bool) Db::name($table)->where('id', $sourceId)->whereNull('deleted_at')->find();
    }

    private function date(mixed $value, string $label): string
    {
        $date = trim((string) ($value ?? ''));
        $parsed = \DateTimeImmutable::createFromFormat('Y-m-d', $date);
        if (!$parsed || $parsed->format('Y-m-d') !== $date) {
            throw new BusinessException(422, $label . '格式必须为 YYYY-MM-DD');
        }

        return $date;
    }
}
