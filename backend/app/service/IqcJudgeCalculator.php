<?php

namespace app\service;

use app\exception\BusinessException;

final class IqcJudgeCalculator
{
    public static function decimalQuantity(mixed $value, string $label): string
    {
        $text = trim((string) $value);
        if (!preg_match('/^\d{1,14}(?:\.\d{1,4})?$/', $text) || bccomp($text, '0', 4) <= 0) {
            throw new BusinessException(422, $label . '必须大于 0，且最多 14 位整数、4 位小数');
        }

        return $text;
    }

    public static function defectQuantity(mixed $value, string $label, string $inspected): string
    {
        $text = trim((string) $value);
        if (!preg_match('/^\d{1,14}(?:\.\d{1,4})?$/', $text) || bccomp($text, '0', 4) < 0) {
            throw new BusinessException(422, $label . '不能小于 0，且最多 14 位整数、4 位小数');
        }
        if (bccomp($text, $inspected, 4) > 0) {
            throw new BusinessException(422, $label . '不能大于检验数量');
        }

        return $text;
    }

    public static function judgeItem(array $standardItem, array $result, ?array $plan): int
    {
        $judgeType = (int) ($standardItem['judge_type'] ?? 1);
        if ($judgeType === 1) {
            $measured = StandardValueValidator::decimal($result['measured_value'] ?? null, '实测值');
            if ($measured === null) {
                throw new BusinessException(422, '计量型检验项目必须录入实测值');
            }

            $lsl = $standardItem['lsl'] ?? null;
            $usl = $standardItem['usl'] ?? null;
            if ($lsl !== null && bccomp($measured, (string) $lsl, 4) < 0) {
                return 2;
            }
            if ($usl !== null && bccomp($measured, (string) $usl, 4) > 0) {
                return 2;
            }

            return 1;
        }

        if ($judgeType !== 2) {
            throw new BusinessException(422, 'SIP 明细判定方式不正确');
        }

        $inspected = self::decimalQuantity(
            $result['qty_inspected'] ?? ($plan['sample_size'] ?? 0),
            '检验数量'
        );
        $defects = self::defectQuantity($result['qty_defect'] ?? 0, '不良数量', $inspected);

        if ($plan !== null) {
            $ac = max(0, (int) ($plan['ac'] ?? 0));
            $re = max($ac + 1, (int) ($plan['re'] ?? ($ac + 1)));
            if (bccomp($defects, (string) $re, 4) >= 0) {
                return 2;
            }
            if (bccomp($defects, (string) $ac, 4) <= 0) {
                return 1;
            }

            throw new BusinessException(422, '不良数量未落在抽样方案的允收数/拒收数区间');
        }

        return bccomp($defects, '0', 4) === 0 ? 1 : 2;
    }

    public static function judgeOrder(array $itemJudges): int
    {
        if ($itemJudges === []) {
            throw new BusinessException(422, '检验结果不能为空');
        }

        foreach ($itemJudges as $judge) {
            if ((int) $judge === 2) {
                return 2;
            }
        }

        return 1;
    }
}
