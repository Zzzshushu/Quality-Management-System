<?php

namespace app\service;

use app\exception\BusinessException;
use think\facade\Db;

class CodeRuleService
{
    public function list(array $filters, int $page, int $pageSize): array
    {
        $query = Db::name('code_rule')->whereNull('deleted_at');
        $keyword = trim((string) ($filters['keyword'] ?? ''));
        if ($keyword !== '') {
            $query->whereLike('rule_code', '%' . $keyword . '%');
        }        $total = (clone $query)->count();
        return [$query->order('id')->page($page, $pageSize)->select()->toArray(), $total];
    }

    public function save(array $data, int $operatorId): array
    {
        $id = (int) ($data['id'] ?? 0);
        $ruleCode = trim((string) ($data['rule_code'] ?? ''));
        $prefix = trim((string) ($data['prefix'] ?? ''));
        $datePattern = trim((string) ($data['date_pattern'] ?? 'Ymd'));
        $seqLen = (int) ($data['seq_len'] ?? 4);
        $resetType = (int) ($data['reset_type'] ?? 1);

        if (!preg_match('/^[A-Z0-9_]{2,64}$/', $ruleCode) || $prefix === '') {
            throw new BusinessException(422, '规则编码或前缀不正确');
        }
        if ($seqLen < 1 || $seqLen > 12 || !in_array($resetType, [1, 2, 3, 4], true)) {
            throw new BusinessException(422, '流水号位数或重置类型不正确');
        }
        if (!preg_match('/^[YmdHis_-]+$/', $datePattern)) {
            throw new BusinessException(422, '日期格式不正确');
        }

        $duplicate = Db::name('code_rule')->where('rule_code', $ruleCode)->whereNull('deleted_at');
        if ($id > 0) {
            $duplicate->where('id', '<>', $id);
        }
        if ($duplicate->find()) {
            throw new BusinessException(422, '规则编码已存在');
        }

        $fields = [
            'rule_code' => $ruleCode,
            'prefix' => $prefix,
            'date_pattern' => $datePattern,
            'seq_len' => $seqLen,
            'reset_type' => $resetType,
            'remark' => trim((string) ($data['remark'] ?? '')) ?: null,
            'updated_by' => $operatorId,
        ];
        if ($id > 0) {
            if (!Db::name('code_rule')->where('id', $id)->whereNull('deleted_at')->find()) {
                throw new BusinessException(4004, '编码规则不存在');
            }
            Db::name('code_rule')->where('id', $id)->update($fields);
        } else {
            $fields['current_seq'] = 0;
            $fields['created_by'] = $operatorId;
            $id = (int) Db::name('code_rule')->insertGetId($fields);
        }
        return Db::name('code_rule')->where('id', $id)->find();
    }

    public function delete(int $id, int $operatorId): void
    {
        if (!Db::name('code_rule')->where('id', $id)->whereNull('deleted_at')->find()) {
            throw new BusinessException(4004, '编码规则不存在');
        }
        Db::name('code_rule')->where('id', $id)->update([
            'deleted_at' => date('Y-m-d H:i:s'),
            'updated_by' => $operatorId,
        ]);
    }

    public function next(string $ruleCode): string
    {
        if (!preg_match('/^[A-Z0-9_]+$/', $ruleCode)) {
            throw new BusinessException(422, '规则编码不合法');
        }

        return Db::transaction(function () use ($ruleCode): string {
            $rule = Db::name('code_rule')
                ->where('rule_code', $ruleCode)
                ->whereNull('deleted_at')
                ->lock(true)
                ->find();

            if (!$rule) {
                throw new BusinessException(4004, '编码规则不存在');
            }

            $now = date('Y-m-d H:i:s');
            $seq = (int) $rule['current_seq'];
            $resetType = (int) $rule['reset_type'];
            $updatedAt = (string) ($rule['updated_at'] ?? '');
            $shouldReset =
                ($resetType === 1 && substr($updatedAt, 0, 10) !== date('Y-m-d')) ||
                ($resetType === 2 && substr($updatedAt, 0, 7) !== date('Y-m')) ||
                ($resetType === 3 && substr($updatedAt, 0, 4) !== date('Y'));

            $seq = $shouldReset ? 1 : $seq + 1;
            $datePattern = (string) ($rule['date_pattern'] ?: 'Ymd');
            if (!preg_match('/^[YmdHis_-]+$/', $datePattern)) {
                throw new BusinessException(500, '日期编码规则配置不合法');
            }

            Db::name('code_rule')->where('id', (int) $rule['id'])->update([
                'current_seq' => $seq,
                'updated_at' => $now,
            ]);

            return (string) $rule['prefix']
                . date($datePattern)
                . str_pad((string) $seq, (int) $rule['seq_len'], '0', STR_PAD_LEFT);
        });
    }
}
