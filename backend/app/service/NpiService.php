<?php

namespace app\service;

use app\exception\BusinessException;
use app\model\NpiProject;
use think\facade\Db;

class NpiService
{
    private const STATUS_NAMES = [
        NpiState::IN_PROGRESS => '进行中',
        NpiState::COMPLETED => '已完成',
    ];

    private const STAGE_NAMES = [
        'EV' => '工程验证 EV',
        'DV' => '设计验证 DV',
        'PV' => '生产验证 PV',
        'MP' => '量产 MP',
    ];

    public function list(array $filters, int $page, int $pageSize): array
    {
        $query = NpiProject::whereNull('deleted_at');
        foreach (['id', 'product_id', 'customer_id', 'owner_id', 'status'] as $field) {
            if (isset($filters[$field]) && $filters[$field] !== '') {
                $query->where($field, (int) $filters[$field]);
            }
        }
        $stage = strtoupper(trim((string) ($filters['stage'] ?? '')));
        if ($stage !== '') {
            if (NpiState::stageIndex($stage) < 1) {
                throw new BusinessException(422, 'NPI 阶段只能为 EV、DV、PV 或 MP');
            }
            $query->where('stage', $stage);
        }
        $keyword = trim((string) ($filters['keyword'] ?? ''));
        if ($keyword !== '') {
            $query->where(function ($q) use ($keyword): void {
                $q->whereLike('npi_no', '%' . $keyword . '%')
                    ->whereOr('project_name', 'like', '%' . $keyword . '%')
                    ->whereOr('sample_eval', 'like', '%' . $keyword . '%')
                    ->whereOr('risk_desc', 'like', '%' . $keyword . '%')
                    ->whereOr('trial_status', 'like', '%' . $keyword . '%');
            });
        }

        $total = (clone $query)->count();
        $rows = $query->order('id', 'desc')->page($page, $pageSize)->select()->toArray();
        $this->attachMetadata($rows);

        return [$rows, $total];
    }

    public function validateLinkProject(mixed $value): ?int
    {
        (new PermissionService())->assert('npi:list');
        if ($value === null) {
            return null;
        }
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false || !NpiProject::where('id', $id)->whereNull('deleted_at')->find()) {
            throw new BusinessException(422, 'NPI 项目不存在');
        }

        return $id;
    }

    public function save(array $data, int $operatorId): array
    {
        $id = (int) ($data['id'] ?? 0);
        $existing = null;
        if ($id > 0) {
            $existing = NpiProject::where('id', $id)->whereNull('deleted_at')->find();
            if (!$existing) {
                throw new BusinessException(4004, 'NPI 项目不存在');
            }
            if ((int) $existing->status === NpiState::COMPLETED) {
                throw new BusinessException(4009, '已完成的 NPI 项目不能再次修改');
            }
        }

        $targetStatus = array_key_exists('status', $data)
            ? (int) $data['status']
            : ($existing ? (int) $existing->status : NpiState::IN_PROGRESS);
        if (!array_key_exists($targetStatus, self::STATUS_NAMES)) {
            throw new BusinessException(422, 'NPI 状态只能为进行中或已完成');
        }
        if (!$existing && $targetStatus !== NpiState::IN_PROGRESS) {
            throw new BusinessException(422, '新建 NPI 项目必须从进行中状态开始');
        }

        $npiNo = trim((string) ($data['npi_no'] ?? ($existing->npi_no ?? '')));
        if ($npiNo === '' && !$existing) {
            $npiNo = (new CodeRuleService())->next('NPI');
        }
        $projectName = trim((string) ($data['project_name'] ?? ($existing->project_name ?? '')));
        $stage = strtoupper(trim((string) ($data['stage'] ?? ($existing->stage ?? 'EV'))));
        $productId = (int) ($data['product_id'] ?? ($existing->product_id ?? 0)) ?: null;
        $customerId = (int) ($data['customer_id'] ?? ($existing->customer_id ?? 0)) ?: null;
        $sampleEval = $this->nullableText($data['sample_eval'] ?? ($existing->sample_eval ?? null), '样品评估', 20000);
        $riskDesc = $this->nullableText($data['risk_desc'] ?? ($existing->risk_desc ?? null), '风险识别', 20000);
        $trialStatus = $this->nullableText($data['trial_status'] ?? ($existing->trial_status ?? null), '试产跟进状态', 64);
        $sipId = (int) ($data['sip_id'] ?? ($existing->sip_id ?? 0)) ?: null;
        $ownerId = (int) ($data['owner_id'] ?? ($existing->owner_id ?? $operatorId)) ?: null;

        $this->assertText($npiNo, 'NPI 编号', 64);
        if (!preg_match('/^[A-Za-z0-9_.-]+$/', $npiNo)) {
            throw new BusinessException(422, 'NPI 编号只能包含字母、数字、点、下划线和连字符');
        }
        $this->assertText($projectName, '项目名称', 128);
        if (NpiState::stageIndex($stage) < 1) {
            throw new BusinessException(422, 'NPI 阶段只能为 EV、DV、PV 或 MP');
        }
        if (!$existing && $stage !== 'EV') {
            throw new BusinessException(422, '新建 NPI 项目必须从 EV 阶段开始');
        }
        if ($existing && !NpiState::canMoveStage((string) $existing->stage, $stage)) {
            throw new BusinessException(4009, 'NPI 阶段只能保持当前阶段或向前推进一个阶段');
        }
        if ($productId !== null && !Db::name('product')->where('id', $productId)->whereNull('deleted_at')->find()) {
            throw new BusinessException(422, '关联产品不存在');
        }
        if ($customerId !== null && !Db::name('customer')->where('id', $customerId)->whereNull('deleted_at')->find()) {
            throw new BusinessException(422, '关联客户不存在');
        }
        if ($ownerId !== null && !Db::name('user')->where('id', $ownerId)->whereNull('deleted_at')->find()) {
            throw new BusinessException(422, '项目负责人不存在');
        }
        if ($sipId !== null && !Db::name('inspection_standard')->where('id', $sipId)->whereNull('deleted_at')->find()) {
            throw new BusinessException(422, '关联 SIP 不存在');
        }
        if ($targetStatus === NpiState::COMPLETED) {
            if (!NpiState::isFinalStage($stage)) {
                throw new BusinessException(4009, 'NPI 项目必须进入 MP 阶段后才能完成');
            }
            if ($sampleEval === null || $riskDesc === null || $trialStatus === null) {
                throw new BusinessException(4009, '完成 NPI 前必须填写样品评估、风险识别和试产跟进状态');
            }
            if ($sipId === null) {
                throw new BusinessException(4009, '完成 NPI 前必须关联 SIP');
            }
            $sip = Db::name('inspection_standard')->where('id', $sipId)->whereNull('deleted_at')->find();
            if (!$sip || (int) $sip['status'] !== 2) {
                throw new BusinessException(4009, '完成 NPI 前关联 SIP 必须处于生效状态');
            }
        }
        $duplicate = Db::name('npi_project')->where('npi_no', $npiNo);
        if ($id > 0) {
            $duplicate->where('id', '<>', $id);
        }
        if ($duplicate->find()) {
            throw new BusinessException(422, 'NPI 编号已存在');
        }

        $values = [
            'npi_no' => $npiNo,
            'project_name' => $projectName,
            'product_id' => $productId,
            'customer_id' => $customerId,
            'stage' => $stage,
            'sample_eval' => $sampleEval,
            'risk_desc' => $riskDesc,
            'trial_status' => $trialStatus,
            'sip_id' => $sipId,
            'owner_id' => $ownerId,
            'status' => $targetStatus,
            'updated_by' => $operatorId,
        ];
        if ($existing) {
            NpiProject::where('id', $id)->update($values);
        } else {
            $values['created_by'] = $operatorId;
            $id = (int) NpiProject::create($values)->getKey();
        }

        return $this->detail($id);
    }

    private function detail(int $id): array
    {
        [$rows] = $this->list(['id' => $id], 1, 1);
        if ($rows === []) {
            throw new BusinessException(4004, 'NPI 项目不存在');
        }

        return $rows[0];
    }

    private function attachMetadata(array &$rows): void
    {
        if ($rows === []) {
            return;
        }
        $productIds = array_values(array_unique(array_filter(array_map(
            static fn (array $row): int => (int) ($row['product_id'] ?? 0),
            $rows
        ))));
        $customerIds = array_values(array_unique(array_filter(array_map(
            static fn (array $row): int => (int) ($row['customer_id'] ?? 0),
            $rows
        ))));
        $ownerIds = array_values(array_unique(array_filter(array_map(
            static fn (array $row): int => (int) ($row['owner_id'] ?? 0),
            $rows
        ))));
        $sipIds = array_values(array_unique(array_filter(array_map(
            static fn (array $row): int => (int) ($row['sip_id'] ?? 0),
            $rows
        ))));
        $products = $productIds === [] ? [] : Db::name('product')->whereIn('id', $productIds)
            ->whereNull('deleted_at')->field('id,product_code,product_name')->select()->toArray();
        $customers = $customerIds === [] ? [] : Db::name('customer')->whereIn('id', $customerIds)
            ->whereNull('deleted_at')->field('id,customer_code,customer_name')->select()->toArray();
        $owners = $ownerIds === [] ? [] : Db::name('user')->whereIn('id', $ownerIds)
            ->whereNull('deleted_at')->field('id,username,real_name')->select()->toArray();
        $sips = $sipIds === [] ? [] : Db::name('inspection_standard')->whereIn('id', $sipIds)
            ->whereNull('deleted_at')->field('id,std_no,std_name,version,status')->select()->toArray();
        $productMap = array_column($products, null, 'id');
        $customerMap = array_column($customers, null, 'id');
        $ownerMap = array_column($owners, null, 'id');
        $sipMap = array_column($sips, null, 'id');

        foreach ($rows as &$row) {
            $product = $productMap[(int) ($row['product_id'] ?? 0)] ?? [];
            $customer = $customerMap[(int) ($row['customer_id'] ?? 0)] ?? [];
            $owner = $ownerMap[(int) ($row['owner_id'] ?? 0)] ?? [];
            $sip = $sipMap[(int) ($row['sip_id'] ?? 0)] ?? [];
            $status = (int) $row['status'];
            $stage = strtoupper((string) ($row['stage'] ?? ''));
            $stageIndex = NpiState::stageIndex($stage);
            $row['product_code'] = $product['product_code'] ?? null;
            $row['product_name'] = $product['product_name'] ?? null;
            $row['customer_code'] = $customer['customer_code'] ?? null;
            $row['customer_name'] = $customer['customer_name'] ?? null;
            $row['owner_name'] = $owner['real_name'] ?? ($owner['username'] ?? null);
            $row['sip_no'] = $sip['std_no'] ?? null;
            $row['sip_name'] = $sip['std_name'] ?? null;
            $row['sip_version'] = $sip['version'] ?? null;
            $row['sip_status'] = $sip['status'] ?? null;
            $row['stage_name'] = self::STAGE_NAMES[$stage] ?? '未知';
            $row['stage_index'] = $stageIndex > 0 ? $stageIndex : 0;
            $row['stage_progress'] = $stageIndex > 0 ? $stageIndex * 25 : 0;
            $row['status_name'] = self::STATUS_NAMES[$status] ?? '未知';
            $row['next_stage'] = NpiState::nextStage($stage);
            $row['can_edit'] = $status === NpiState::IN_PROGRESS;
            $row['can_advance'] = $status === NpiState::IN_PROGRESS && $row['next_stage'] !== null;
            $completionMissing = [];
            if ($status === NpiState::IN_PROGRESS) {
                if ($stage !== 'MP') {
                    $completionMissing[] = 'MP_STAGE';
                }
                if (empty($row['sample_eval'])) {
                    $completionMissing[] = 'SAMPLE_EVAL';
                }
                if (empty($row['risk_desc'])) {
                    $completionMissing[] = 'RISK_DESC';
                }
                if (empty($row['trial_status'])) {
                    $completionMissing[] = 'TRIAL_STATUS';
                }
                if (empty($row['sip_id']) || (int) ($row['sip_status'] ?? 0) !== 2) {
                    $completionMissing[] = 'EFFECTIVE_SIP';
                }
            }
            $row['completion_missing'] = $completionMissing;
            $row['can_complete'] = $status === NpiState::IN_PROGRESS && $completionMissing === [];
            $row['next_action'] = $status === NpiState::COMPLETED
                ? 'CLOSED'
                : ($row['can_complete'] ? 'COMPLETE' : ($row['can_advance'] ? 'ADVANCE_STAGE' : 'COMPLETE_PROJECT'));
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
}
