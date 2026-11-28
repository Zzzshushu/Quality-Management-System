<?php

namespace app\service;

use app\exception\BusinessException;
use app\model\SupplierAssess;
use app\model\SupplierImprove;
use think\facade\Db;

class SupplierAssessService
{
    public function list(array $filters, int $page, int $pageSize): array
    {
        $query = SupplierAssess::whereNull('deleted_at');
        foreach (['id', 'supplier_id', 'assessor_id'] as $field) {
            if (isset($filters[$field]) && $filters[$field] !== '') {
                $query->where($field, (int) $filters[$field]);
            }
        }
        $period = trim((string) ($filters['period'] ?? ''));
        if ($period !== '') {
            if (!$this->validPeriod($period)) {
                throw new BusinessException(422, '考核周期格式必须为 YYYY-MM');
            }
            $query->where('period', $period);
        }
        $grade = strtoupper(trim((string) ($filters['grade'] ?? '')));
        if ($grade !== '') {
            if (!in_array($grade, ['A', 'B', 'C', 'D'], true)) {
                throw new BusinessException(422, '供应商考核等级只能为 A、B、C 或 D');
            }
            $query->where('grade', $grade);
        }
        $keyword = trim((string) ($filters['keyword'] ?? ''));
        if ($keyword !== '') {
            $query->where(function ($q) use ($keyword): void {
                $q->whereLike('assess_no', '%' . $keyword . '%')
                    ->whereOr('period', 'like', '%' . $keyword . '%')
                    ->whereOr('remark', 'like', '%' . $keyword . '%');
            });
        }

        $total = (clone $query)->count();
        $rows = $query->order('period', 'desc')->order('id', 'desc')
            ->page($page, $pageSize)->select()->toArray();
        $this->attachMetadata($rows);

        return [$rows, $total];
    }

    public function save(array $data, int $operatorId): array
    {
        $id = (int) ($data['id'] ?? 0);
        $existing = null;
        if ($id > 0) {
            $existing = SupplierAssess::where('id', $id)->whereNull('deleted_at')->find();
            if (!$existing) {
                throw new BusinessException(4004, '供应商考核记录不存在');
            }
        }

        $supplierId = (int) ($data['supplier_id'] ?? ($existing->supplier_id ?? 0));
        if ($supplierId < 1 || !Db::name('supplier')->where('id', $supplierId)->whereNull('deleted_at')->find()) {
            throw new BusinessException(422, '供应商不存在');
        }
        $period = trim((string) ($data['period'] ?? ($existing->period ?? '')));
        if (!$this->validPeriod($period)) {
            throw new BusinessException(422, '考核周期格式必须为 YYYY-MM');
        }
        $qualityScore = $this->score($data['quality_score'] ?? ($existing->quality_score ?? 0), '质量得分');
        $deliverScore = $this->score($data['deliver_score'] ?? ($existing->deliver_score ?? 0), '交付得分');
        $serviceScore = $this->score($data['service_score'] ?? ($existing->service_score ?? 0), '服务得分');
        $totalScore = SupplierQualityState::totalScore($qualityScore, $deliverScore, $serviceScore);
        $grade = SupplierQualityState::grade($totalScore);
        $assessDate = $this->date($data['assess_date'] ?? ($existing->assess_date ?? date('Y-m-d')), '考核日期');
        $assessorId = (int) ($data['assessor_id'] ?? ($existing->assessor_id ?? $operatorId));
        if ($assessorId < 1 || !Db::name('user')->where('id', $assessorId)->whereNull('deleted_at')->find()) {
            throw new BusinessException(422, '考核人不存在');
        }
        $remark = trim((string) ($data['remark'] ?? ($existing->remark ?? '')));
        if (mb_strlen($remark) > 255) {
            throw new BusinessException(422, '备注不能超过 255 字');
        }

        $assessNo = trim((string) ($data['assess_no'] ?? ($existing->assess_no ?? '')));
        if ($assessNo === '' && !$existing) {
            $assessNo = (new CodeRuleService())->next('ASSESS');
        }
        if ($assessNo === '' || strlen($assessNo) > 64 || !preg_match('/^[A-Za-z0-9_.-]+$/', $assessNo)) {
            throw new BusinessException(422, '考核单号格式不正确');
        }
        $duplicateNo = Db::name('supplier_assess')->where('assess_no', $assessNo);
        if ($id > 0) {
            $duplicateNo->where('id', '<>', $id);
        }
        if ($duplicateNo->find()) {
            throw new BusinessException(422, '考核单号已存在');
        }
        $duplicatePeriod = Db::name('supplier_assess')
            ->where('supplier_id', $supplierId)->where('period', $period)->whereNull('deleted_at');
        if ($id > 0) {
            $duplicatePeriod->where('id', '<>', $id);
        }
        if ($duplicatePeriod->find()) {
            throw new BusinessException(422, '该供应商在所选周期已存在考核记录');
        }

        $values = [
            'assess_no' => $assessNo,
            'supplier_id' => $supplierId,
            'period' => $period,
            'quality_score' => $qualityScore,
            'deliver_score' => $deliverScore,
            'service_score' => $serviceScore,
            'total_score' => $totalScore,
            'grade' => $grade,
            'assess_date' => $assessDate,
            'assessor_id' => $assessorId,
            'remark' => $remark === '' ? null : $remark,
            'updated_by' => $operatorId,
        ];
        if ($existing) {
            SupplierAssess::where('id', $id)->update($values);
        } else {
            $values['created_by'] = $operatorId;
            $id = (int) SupplierAssess::create($values)->getKey();
        }

        if (SupplierQualityState::isLowGrade($grade)) {
            $this->ensureLowGradeImprovement($id, $supplierId, $period, $totalScore, $assessDate, $operatorId);
        }

        return $this->detail($id);
    }

    private function ensureLowGradeImprovement(
        int $assessId,
        int $supplierId,
        string $period,
        float $totalScore,
        string $assessDate,
        int $operatorId
    ): void {
        $exists = SupplierImprove::where('source_type', SupplierQualityState::SOURCE_ASSESS)
            ->where('source_id', $assessId)->whereNull('deleted_at')->find();
        if ($exists) {
            return;
        }

        SupplierImprove::create([
            'improve_no' => (new CodeRuleService())->next('IMPROVE'),
            'supplier_id' => $supplierId,
            'source_type' => SupplierQualityState::SOURCE_ASSESS,
            'source_id' => $assessId,
            'problem' => sprintf('供应商 %s 考核等级为 D，总得分 %.2f', $period, $totalScore),
            'require_desc' => '请针对质量、交付与服务薄弱项提交改善措施，并在截止日期前完成回复。',
            'deadline' => date('Y-m-d', strtotime($assessDate . ' +30 days')),
            'reply_content' => null,
            'verify_result' => SupplierQualityState::VERIFY_PENDING,
            'status' => SupplierQualityState::IMPROVE_PENDING_REPLY,
            'close_date' => null,
            'created_by' => $operatorId,
            'updated_by' => $operatorId,
        ]);
    }

    private function detail(int $id): array
    {
        [$rows] = $this->list(['id' => $id], 1, 1);
        if ($rows === []) {
            throw new BusinessException(4004, '供应商考核记录不存在');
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
        $assessorIds = array_values(array_unique(array_filter(array_map(
            static fn (array $row): int => (int) ($row['assessor_id'] ?? 0),
            $rows
        ))));
        $assessIds = array_map(static fn (array $row): int => (int) $row['id'], $rows);
        $suppliers = $supplierIds === [] ? [] : Db::name('supplier')->whereIn('id', $supplierIds)
            ->whereNull('deleted_at')->field('id,supplier_code,supplier_name')->select()->toArray();
        $assessors = $assessorIds === [] ? [] : Db::name('user')->whereIn('id', $assessorIds)
            ->whereNull('deleted_at')->field('id,username,real_name')->select()->toArray();
        $improvements = Db::name('supplier_improve')
            ->where('source_type', SupplierQualityState::SOURCE_ASSESS)
            ->whereIn('source_id', $assessIds)->whereNull('deleted_at')
            ->field('id,improve_no,source_id,status')->select()->toArray();
        $supplierMap = array_column($suppliers, null, 'id');
        $assessorMap = array_column($assessors, null, 'id');
        $improveMap = array_column($improvements, null, 'source_id');

        foreach ($rows as &$row) {
            $supplier = $supplierMap[(int) $row['supplier_id']] ?? [];
            $assessor = $assessorMap[(int) ($row['assessor_id'] ?? 0)] ?? [];
            $improvement = $improveMap[(int) $row['id']] ?? [];
            $row['supplier_code'] = $supplier['supplier_code'] ?? null;
            $row['supplier_name'] = $supplier['supplier_name'] ?? null;
            $row['assessor_name'] = $assessor['real_name'] ?? ($assessor['username'] ?? null);
            $row['is_low_grade'] = SupplierQualityState::isLowGrade((string) $row['grade']);
            $row['can_edit'] = true;
            $row['improvement_id'] = $improvement['id'] ?? null;
            $row['improvement_no'] = $improvement['improve_no'] ?? null;
            $row['improvement_status'] = $improvement['status'] ?? null;
            $row['next_action'] = $row['is_low_grade'] ? 'RECTIFY' : 'MONITOR';
        }
    }

    private function validPeriod(string $period): bool
    {
        return (bool) preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period);
    }

    private function score(mixed $value, string $label): float
    {
        if (!is_numeric($value)) {
            throw new BusinessException(422, $label . '必须为数字');
        }
        $score = round((float) $value, 2);
        if ($score < 0 || $score > 100) {
            throw new BusinessException(422, $label . '必须在 0 到 100 之间');
        }

        return $score;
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
