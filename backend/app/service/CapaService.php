<?php

namespace app\service;

use app\exception\BusinessException;
use DateTimeImmutable;
use think\facade\Db;

class CapaService
{
    private const STATUS_NAMES = [
        CapaState::IN_PROGRESS => '进行中',
        CapaState::PENDING_VERIFY => '待验证',
        CapaState::CLOSED => '已关闭',
    ];

    private const VERIFY_NAMES = [1 => '有效', 2 => '无效', 3 => '待验证'];
    private const SOURCE_TYPES = ['NCR', 'COMPLAINT', '8D', 'AUDIT', 'OTHER'];

    public function list(array $filters, int $page, int $pageSize): array
    {
        $query = Db::name('capa')->whereNull('deleted_at');
        foreach (['id', 'source_id', 'action_type', 'owner_id', 'dept_id', 'status', 'verify_result'] as $field) {
            if (isset($filters[$field]) && $filters[$field] !== '') {
                $query->where($field, (int) $filters[$field]);
            }
        }
        $sourceType = $this->normalizeSourceType($filters['source_type'] ?? '', false);
        if ($sourceType !== null) {
            $query->where('source_type', $sourceType);
        }
        $keyword = trim((string) ($filters['keyword'] ?? ''));
        if ($keyword !== '') {
            $query->where(function ($q) use ($keyword): void {
                $q->whereLike('capa_no', '%' . $keyword . '%')
                    ->whereOr('problem_desc', 'like', '%' . $keyword . '%')
                    ->whereOr('root_cause', 'like', '%' . $keyword . '%')
                    ->whereOr('action', 'like', '%' . $keyword . '%');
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

    public function save(array $data, int $operatorId): array
    {
        return Db::transaction(fn (): array => $this->saveLocked($data, $operatorId));
    }

    private function saveLocked(array $data, int $operatorId): array
    {
        $id = (int) ($data['id'] ?? 0);
        $existing = $id > 0 ? $this->findCapa($id, true) : null;
        if ($existing !== null && !CapaState::canEdit((int) $existing['status'])) {
            throw new BusinessException(4009, '已关闭的 CAPA 不能修改');
        }

        $sourceType = $this->normalizeSourceType(
            $data['source_type'] ?? $existing['source_type'] ?? 'OTHER',
            true
        );
        $sourceId = array_key_exists('source_id', $data)
            ? ((int) $data['source_id'] ?: null)
            : ($sourceType === ($existing['source_type'] ?? null) ? ((int) ($existing['source_id'] ?? 0) ?: null) : null);
        if ($sourceId !== null) {
            $this->assertSource($sourceType, $sourceId);
        }
        $problemDesc = $this->requiredText(
            $data['problem_desc'] ?? $existing['problem_desc'] ?? null,
            '问题描述',
            500
        );
        $rootCause = $this->nullableText($data['root_cause'] ?? $existing['root_cause'] ?? null, '根本原因', 500);
        $action = $this->nullableText($data['action'] ?? $existing['action'] ?? null, '措施内容', 1000);
        $actionType = (int) ($data['action_type'] ?? $existing['action_type'] ?? 1);
        if (!in_array($actionType, [1, 2], true)) {
            throw new BusinessException(422, '措施类型只能为纠正或预防');
        }
        $ownerId = (int) ($data['owner_id'] ?? $existing['owner_id'] ?? 0) ?: $operatorId;
        $this->assertActiveUser($ownerId, 'CAPA 责任人');
        $deptId = (int) ($data['dept_id'] ?? $existing['dept_id'] ?? 0) ?: null;
        if ($deptId !== null) {
            $this->assertActiveMaster('dept', $deptId, '责任部门');
        }
        $dueDate = $this->nullableDate($data['due_date'] ?? $existing['due_date'] ?? null, '要求完成日期');
        $completeDate = $this->nullableDate($data['complete_date'] ?? $existing['complete_date'] ?? null, '实际完成日期');
        $requestedStatus = (int) ($data['status'] ?? $existing['status'] ?? CapaState::IN_PROGRESS);
        if (!in_array($requestedStatus, [CapaState::IN_PROGRESS, CapaState::PENDING_VERIFY], true)) {
            throw new BusinessException(422, 'CAPA 保存状态只能为进行中或待验证');
        }
        if (
            $requestedStatus === CapaState::IN_PROGRESS
            && $existing !== null
            && (int) $existing['status'] === CapaState::PENDING_VERIFY
        ) {
            throw new BusinessException(4009, '待验证 CAPA 不能直接退回进行中');
        }
        if ($requestedStatus === CapaState::PENDING_VERIFY) {
            if ($rootCause === null || $action === null || $completeDate === null) {
                throw new BusinessException(422, '提交验证前必须填写根本原因、措施内容和实际完成日期');
            }
        }

        $values = [
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'problem_desc' => $problemDesc,
            'root_cause' => $rootCause,
            'action' => $action,
            'action_type' => $actionType,
            'owner_id' => $ownerId,
            'dept_id' => $deptId,
            'due_date' => $dueDate,
            'complete_date' => $completeDate,
            'status' => $requestedStatus,
            'verify_result' => $requestedStatus === CapaState::PENDING_VERIFY ? 3 : ($existing['verify_result'] ?? null),
            'updated_by' => $operatorId,
        ];
        if ($existing === null) {
            $values['capa_no'] = (new CodeRuleService())->next('CAPA');
            $values['created_by'] = $operatorId;
            $id = (int) Db::name('capa')->insertGetId($values);
        } else {
            Db::name('capa')->where('id', $id)->update($values);
        }

        return $this->detail($id);
    }

    public function verify(array $data, int $operatorId): array
    {
        $id = (int) ($data['id'] ?? 0);
        if ($id <= 0) {
            throw new BusinessException(422, 'CAPA ID 不能为空');
        }
        $result = (int) ($data['verify_result'] ?? 0);
        if (!in_array($result, [1, 2], true)) {
            throw new BusinessException(422, '验证结果只能为有效或无效');
        }
        Db::transaction(function () use ($id, $result, $operatorId): void {
            $capa = $this->findCapa($id, true);
            if (!CapaState::canVerify((int) $capa['status'])) {
                throw new BusinessException(4009, '只有待验证 CAPA 可以执行效果验证');
            }
            Db::name('capa')->where('id', $id)->update([
                'status' => CapaState::statusAfterVerify($result),
                'verify_result' => $result,
                'verify_by' => $operatorId,
                'updated_by' => $operatorId,
            ]);
        });

        return $this->detail($id);
    }

    private function detail(int $id): array
    {
        [$rows] = $this->list(['id' => $id], 1, 1);
        if ($rows === []) {
            throw new BusinessException(4004, 'CAPA 不存在');
        }

        return $rows[0];
    }

    private function attachMetadata(array &$rows): void
    {
        if ($rows === []) {
            return;
        }
        $ncrIds = [];
        $complaintIds = [];
        $reportIds = [];
        $auditIds = [];
        foreach ($rows as $row) {
            $sourceId = (int) ($row['source_id'] ?? 0);
            if ($sourceId <= 0) {
                continue;
            }
            if ($row['source_type'] === 'NCR') {
                $ncrIds[] = $sourceId;
            } elseif ($row['source_type'] === 'COMPLAINT') {
                $complaintIds[] = $sourceId;
            } elseif ($row['source_type'] === '8D') {
                $reportIds[] = $sourceId;
            } elseif ($row['source_type'] === 'AUDIT') {
                $auditIds[] = $sourceId;
            }
        }
        $sourceMap = [];
        if ($ncrIds !== []) {
            foreach (
                Db::name('nonconformance')->whereIn('id', $ncrIds)->whereNull('deleted_at')
                ->field('id,ncr_no,defect_desc,status')->select()->toArray() as $source
            ) {
                $sourceMap['NCR:' . $source['id']] = ['no' => $source['ncr_no'], 'problem' => $source['defect_desc'], 'status' => $source['status']];
            }
        }
        if ($complaintIds !== []) {
            foreach (
                Db::name('complaint')->whereIn('id', $complaintIds)->whereNull('deleted_at')
                ->field('id,complaint_no,description,status')->select()->toArray() as $source
            ) {
                $sourceMap['COMPLAINT:' . $source['id']] = ['no' => $source['complaint_no'], 'problem' => $source['description'], 'status' => $source['status']];
            }
        }
        if ($reportIds !== []) {
            foreach (
                Db::name('8d_report')->whereIn('id', $reportIds)->whereNull('deleted_at')
                ->field('id,report_no,d2_problem,status')->select()->toArray() as $source
            ) {
                $sourceMap['8D:' . $source['id']] = ['no' => $source['report_no'], 'problem' => $source['d2_problem'], 'status' => $source['status']];
            }
        }
        if ($auditIds !== []) {
            foreach (
                Db::name('audit_record')->whereIn('id', $auditIds)->whereNull('deleted_at')
                ->field('id,audit_no')->select()->toArray() as $source
            ) {
                $sourceMap['AUDIT:' . $source['id']] = ['no' => $source['audit_no']];
            }
        }
        $userIds = $this->positiveIds(array_merge(
            array_column($rows, 'owner_id'),
            array_column($rows, 'verify_by'),
            array_column($rows, 'created_by'),
            array_column($rows, 'updated_by')
        ));
        $deptIds = $this->positiveIds(array_column($rows, 'dept_id'));
        $users = $userIds === [] ? [] : Db::name('user')->whereIn('id', $userIds)
            ->field('id,username,real_name')->select()->toArray();
        $userMap = array_column($users, null, 'id');
        $depts = $deptIds === [] ? [] : Db::name('dept')->whereIn('id', $deptIds)
            ->field('id,dept_name')->select()->toArray();
        $deptMap = array_column($depts, null, 'id');

        foreach ($rows as &$row) {
            $source = $sourceMap[$row['source_type'] . ':' . (int) ($row['source_id'] ?? 0)] ?? [];
            $owner = $userMap[(int) ($row['owner_id'] ?? 0)] ?? [];
            $verifier = $userMap[(int) ($row['verify_by'] ?? 0)] ?? [];
            $row['source_no'] = $source['no'] ?? null;
            $row['source_problem'] = $source['problem'] ?? null;
            $row['source_status'] = $source['status'] ?? null;
            $row['owner_name'] = $owner['real_name'] ?? ($owner['username'] ?? null);
            $row['verify_by_name'] = $verifier['real_name'] ?? ($verifier['username'] ?? null);
            $row['dept_name'] = $deptMap[(int) ($row['dept_id'] ?? 0)]['dept_name'] ?? null;
            $row['status_name'] = self::STATUS_NAMES[(int) $row['status']] ?? '未知';
            $row['verify_name'] = isset($row['verify_result']) && $row['verify_result'] !== null
                ? (self::VERIFY_NAMES[(int) $row['verify_result']] ?? null)
                : null;
            $row['can_edit'] = CapaState::canEdit((int) $row['status']);
            $row['can_submit_verify'] = CapaState::canSubmitVerify((int) $row['status']);
            $row['can_verify'] = CapaState::canVerify((int) $row['status']);
            $row['next_action'] = match ((int) $row['status']) {
                CapaState::IN_PROGRESS => 'COMPLETE_AND_SUBMIT_VERIFY',
                CapaState::PENDING_VERIFY => 'VERIFY',
                default => 'CLOSED',
            };
        }
    }

    private function findCapa(int $id, bool $lock = false): array
    {
        $query = Db::name('capa')->where('id', $id)->whereNull('deleted_at');
        if ($lock) {
            $query->lock(true);
        }
        $row = $query->find();
        if (!$row) {
            throw new BusinessException(4004, 'CAPA 不存在');
        }

        return $row;
    }

    private function normalizeSourceType(mixed $value, bool $required): ?string
    {
        $sourceType = strtoupper(trim((string) ($value ?? '')));
        if ($sourceType === '') {
            if ($required) {
                throw new BusinessException(422, 'CAPA 来源类型不能为空');
            }
            return null;
        }
        if (!in_array($sourceType, self::SOURCE_TYPES, true)) {
            throw new BusinessException(422, 'CAPA 来源类型只能为 NCR、COMPLAINT、8D、AUDIT 或 OTHER');
        }

        return $sourceType;
    }

    private function assertSource(string $sourceType, int $sourceId): void
    {
        $table = match ($sourceType) {
            'NCR' => 'nonconformance',
            'COMPLAINT' => 'complaint',
            '8D' => '8d_report',
            default => null,
        };
        if ($table !== null && !Db::name($table)->where('id', $sourceId)->whereNull('deleted_at')->find()) {
            throw new BusinessException(422, 'CAPA 关联来源记录不存在');
        }
    }

    private function assertActiveMaster(string $table, int $id, string $label): void
    {
        $query = Db::name($table)->where('id', $id)->whereNull('deleted_at');
        if ($table !== 'dept') {
            $query->where('status', 1);
        }
        if (!$query->find()) {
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

    private function nullableDate(mixed $value, string $label): ?string
    {
        $text = trim((string) ($value ?? ''));
        if ($text === '') {
            return null;
        }
        return $this->requiredDate($text, $label);
    }

    private function positiveIds(array $values): array
    {
        return array_values(array_unique(array_filter(array_map(
            static fn (mixed $value): int => (int) $value,
            $values
        ))));
    }
}
