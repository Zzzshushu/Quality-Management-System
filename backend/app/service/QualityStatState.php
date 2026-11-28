<?php

namespace app\service;

use DateTimeImmutable;

final class QualityStatState
{
    public const PERIOD_DAY = 1;
    public const PERIOD_WEEK = 2;
    public const PERIOD_MONTH = 3;

    public const DIM_OVERALL = 1;
    public const DIM_PRODUCT = 2;
    public const DIM_PROCESS = 3;
    public const DIM_SUPPLIER = 4;

    public const KPI_OK = 'OK';
    public const KPI_WARNING = 'WARNING';
    public const KPI_ALERT = 'ALERT';
    public const KPI_NO_DATA = 'NO_DATA';

    public static function rate(float $numerator, float $denominator): float
    {
        if ($denominator <= 0) {
            return 0.0;
        }

        return round(max(0.0, $numerator) / $denominator * 100, 3);
    }

    public static function quantities(float $inspectQty, float $defectQty): array
    {
        $inspect = round(max(0.0, $inspectQty), 4);
        $defect = round(min($inspect, max(0.0, $defectQty)), 4);
        $pass = round($inspect - $defect, 4);

        return [
            'inspect_qty' => $inspect,
            'pass_qty' => $pass,
            'defect_qty' => $defect,
            'yield_rate' => self::rate($pass, $inspect),
            'defect_rate' => self::rate($defect, $inspect),
        ];
    }

    public static function kpiStatus(
        string $kpiCode,
        ?float $actual,
        ?float $target,
        ?float $warn
    ): string {
        if ($actual === null || $target === null) {
            return self::KPI_NO_DATA;
        }

        $code = strtoupper(trim($kpiCode));
        $lowerIsBetter = in_array($code, ['DEFECT_RATE'], true);
        $warn = $warn ?? $target;

        if ($lowerIsBetter) {
            if ($actual > $warn) {
                return self::KPI_ALERT;
            }

            return $actual > $target ? self::KPI_WARNING : self::KPI_OK;
        }

        if ($actual < $warn) {
            return self::KPI_ALERT;
        }

        return $actual < $target ? self::KPI_WARNING : self::KPI_OK;
    }

    public static function kpiDirection(string $kpiCode): string
    {
        return strtoupper(trim($kpiCode)) === 'DEFECT_RATE' ? 'LOWER' : 'HIGHER';
    }

    public static function weekStart(string $date): string
    {
        return (new DateTimeImmutable($date))->modify('monday this week')->format('Y-m-d');
    }

    public static function monthStart(string $date): string
    {
        return (new DateTimeImmutable($date))->modify('first day of this month')->format('Y-m-d');
    }

    public static function periodName(int $type): string
    {
        return [self::PERIOD_DAY => '日', self::PERIOD_WEEK => '周', self::PERIOD_MONTH => '月'][$type] ?? '';
    }

    public static function dimensionName(int $type): string
    {
        return [
            self::DIM_OVERALL => '整体',
            self::DIM_PRODUCT => '产品',
            self::DIM_PROCESS => '工序',
            self::DIM_SUPPLIER => '供应商',
        ][$type] ?? '';
    }
}
