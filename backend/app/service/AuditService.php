<?php

namespace app\service;

use app\exception\BusinessException;
use app\model\AuditRecord;
use DateTimeImmutable;
use think\facade\Db;

class AuditService
{
    private const STATUS_NAMES = [
        AuditState::PLANNED => '计划',
        AuditState::IN_PROGRESS => '进行中',
        AuditState::COMPLETED => '已完成',
    ];

    public function list(array $filters, int $page, int $pageSize): array
    {
        $query = AuditRecord::whereNull('deleted_at');
        foreach (['id', 'status'] as $field) {
            if (isset($filters[$field]) && $filters[$field] !== '') {
                $query->where($field, (int) $filters[$field]);
            }
        }
        $auditType = trim((string) ($filters['audit_type'] ?? ''));
        if ($auditType !== '') {
            $query->where('audit_type', $auditType);
        }
        $keyword = trim((string) ($filters['keyword'] ?? ''));
        if ($keyword !== '') {
            $query->where(function ($q) use ($keyword): void {
                $q->whereLike('audit_no', '%' . $keyword . '%')
                    ->whereOr('scope', 'like', '%' . $keyword . '%')
                    ->whereOr('auditor', 'like', '%' . $keyword . '%')
                    ->whereOr('finding', 'like', '%' . $keyword . '%');
            });
        }
        foreach (['date_from' => '>=', 'date_to' => '<='] as $field => $operator) {
            $value = trim((string) ($filters[$field] ?? ''));
            if ($value !== '') {
                $query->where('plan_date', $operator, $this->requiredDate($value, '计划日期'));
            }
        }

        $total = (clone $query)->count();
        $rows = $query->order('id', 'desc')->page($page, $pageSize)->select()->toArray();
        $this->attachMetadata($rows);

        return [$rows, $total];
    }

    public function save(array $data, int $operatorId): array
    {
        $id = (int) ($data['id'] ?? 0);
        $existing = null;
        if ($id > 0) {
            $existing = AuditRecord::where('id', $id)->whereNull('deleted_at')->find();
            if (!$existing) {
                throw new BusinessException(4004, '稽核记录不存在');
            }
        }
        if (($data['action'] ?? '') === 'link_npi') {
            if (!$existing || !array_key_exists('npi_project_id', $data)) {
                throw new BusinessException(422, '请选择记录和关联项目');
            }
            $projectId = (new NpiService())->validateLinkProject($data['npi_project_id']);
            AuditRecord::where('id', $id)->whereNull('deleted_at')->update([
                'npi_project_id' => $projectId,
                'updated_by' => $operatorId,
            ]);

            return $this->detail($id);
        }
        $targetStatus = array_key_exists('status', $data)
            ? (int) $data['status']
            : ($existing ? (int) $existing->status : AuditState::PLANNED);

        if ($existing) {
            $currentStatus = (int) $existing->status;
            if ($targetStatus !== $currentStatus && !AuditState::canTransition($currentStatus, $targetStatus)) {
                throw new BusinessException(4009, '稽核记录状态不允许按该顺序流转');
            }
            if ($currentStatus === AuditState::COMPLETED) {
                throw new BusinessException(4009, '已完成的稽核记录不能再次修改');
            }
        } elseif ($targetStatus !== AuditState::PLANNED) {
            throw new BusinessException(422, '新建稽核记录必须从计划状态开始');
        }

        $auditNo = trim((string) ($data['audit_no'] ?? ($existing->audit_no ?? '')));
        if ($auditNo === '' && !$existing) {
            $auditNo = (new CodeRuleService())->next('AUDIT');
        }
        $auditType = $this->nullableText($data['audit_type'] ?? ($existing->audit_type ?? null), '稽核类型', 32);
        $planDate = array_key_exists('plan_date', $data)
            ? $this->nullableDate($data['plan_date'], '计划日期')
            : ($existing->plan_date ?? null);
        $auditDate = array_key_exists('audit_date', $data)
            ? $this->nullableDate($data['audit_date'], '实际日期')
            : ($existing->audit_date ?? null);
        $scope = $this->nullableText($data['scope'] ?? ($existing->scope ?? null), '稽核范围', 255);
        $auditor = $this->nullableText($data['auditor'] ?? ($existing->auditor ?? null), '稽核员', 64);
        $finding = $this->nullableText($data['finding'] ?? ($existing->finding ?? null), '稽核发现', 65535);
        $ncCount = (int) ($data['nc_count'] ?? ($existing->nc_count ?? 0));
        $reportFileId = (int) ($data['report_file_id'] ?? ($existing->report_file_id ?? 0)) ?: null;

        $this->assertText($auditNo, '稽核单号', 64);
        if (!preg_match('/^[A-Za-z0-9_.-]+$/', $auditNo)) {
            throw new BusinessException(422, '稽核单号只能包含字母、数字、点、下划线和连字符');
        }
        if ($auditType === null || !in_array($auditType, AuditState::TYPES, true)) {
            throw new BusinessException(422, '稽核类型只能为内部、客户或第三方');
        }
        if ($planDate === null) {
            throw new BusinessException(422, '计划日期不能为空');
        }
        if ($scope === null) {
            throw new BusinessException(422, '稽核范围不能为空');
        }
        if ($auditor === null) {
            throw new BusinessException(422, '稽核员不能为空');
        }
        if ($ncCount < 0 || $ncCount > 9999) {
            throw new BusinessException(422, '不符合项数量必须为 0-9999');
        }
        if ($reportFileId !== null && !Db::name('file')->where('id', $reportFileId)->whereNull('deleted_at')->find()) {
            throw new BusinessException(422, '稽核报告附件不存在');
        }
        if ($reportFileId !== null && $reportFileId !== (int) ($existing->report_file_id ?? 0)) {
            (new FileService())->assertAttachable($reportFileId, '稽核报告附件');
        }
        if ($targetStatus === AuditState::COMPLETED) {
            if ($auditDate === null) {
                throw new BusinessException(422, '完成稽核前必须填写实际稽核日期');
            }
            if ($auditDate < $planDate) {
                throw new BusinessException(422, '实际稽核日期不能早于计划日期');
            }
            if ($ncCount > 0 && $finding === null) {
                throw new BusinessException(422, '存在不符合项时必须填写稽核发现');
            }
        }
        $duplicate = Db::name('audit_record')->where('audit_no', $auditNo);
        if ($id > 0) {
            $duplicate->where('id', '<>', $id);
        }
        if ($duplicate->find()) {
            throw new BusinessException(422, '稽核单号已存在');
        }

        $values = [
            'audit_no' => $auditNo,
            'audit_type' => $auditType,
            'plan_date' => $planDate,
            'audit_date' => $auditDate,
            'scope' => $scope,
            'auditor' => $auditor,
            'finding' => $finding,
            'nc_count' => $ncCount,
            'status' => $targetStatus,
            'report_file_id' => $reportFileId,
            'updated_by' => $operatorId,
        ];
        if ($existing) {
            AuditRecord::where('id', $id)->update($values);
        } else {
            $values['created_by'] = $operatorId;
            $id = (int) AuditRecord::create($values)->getKey();
        }

        return $this->detail($id);
    }

    private function detail(int $id): array
    {
        [$rows] = $this->list(['id' => $id], 1, 1);
        if ($rows === []) {
            throw new BusinessException(4004, '稽核记录不存在');
        }

        return $rows[0];
    }

    private function attachMetadata(array &$rows): void
    {
        if ($rows === []) {
            return;
        }
        $fileIds = array_values(array_unique(array_filter(array_map(
            static fn (array $row): int => (int) ($row['report_file_id'] ?? 0),
            $rows
        ))));
        $files = $fileIds === [] ? [] : Db::name('file')->whereIn('id', $fileIds)
            ->whereNull('deleted_at')->field('id,file_name,file_path')->select()->toArray();
        $fileMap = array_column($files, null, 'id');
        $today = date('Y-m-d');

        foreach ($rows as &$row) {
            $file = $fileMap[(int) ($row['report_file_id'] ?? 0)] ?? [];
            $status = (int) $row['status'];
            $row['status_name'] = self::STATUS_NAMES[$status] ?? '未知';
            $row['report_file_name'] = $file['file_name'] ?? null;
            $row['report_file_path'] = $file['file_path'] ?? null;
            $row['is_overdue'] = $status !== AuditState::COMPLETED
                && !empty($row['plan_date'])
                && $row['plan_date'] < $today;
            $row['can_edit'] = $status !== AuditState::COMPLETED;
            $row['can_start'] = $status === AuditState::PLANNED;
            $row['can_complete'] = $status === AuditState::IN_PROGRESS;
            $row['next_action'] = match ($status) {
                AuditState::PLANNED => 'START_AUDIT',
                AuditState::IN_PROGRESS => 'COMPLETE_AUDIT',
                default => 'CLOSED',
            };
        }
    }

    private function assertText(string $value, string $label, int $maxLength): void
    {
        if ($value === '' || mb_strlen($value) > $maxLength) {
            throw new BusinessException(422, $label . '不能为空且不能超过 ' . $maxLength . ' 字');
        }
    }

    private function nullableText(mixed $value, string $label, int $maxLength): ?string
    {
        $text = trim((string) ($value ?? ''));
        if ($text === '') {
            return null;
        }
        if (mb_strlen($text) > $maxLength) {
            throw new BusinessException(422, $label . '不能超过 ' . $maxLength . ' 字');
        }

        return $text;
    }

    private function nullableDate(mixed $value, string $label): ?string
    {
        $text = trim((string) ($value ?? ''));
        if ($text === '') {
            return null;
        }

        return $this->requiredDate($text, $label);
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
