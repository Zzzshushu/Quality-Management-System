<?php

namespace app\service;

use app\exception\BusinessException;
use DateTimeImmutable;

final class ReportExportState
{
    public const TYPE_INSPECTION_SUMMARY = 'inspection_summary';
    public const TYPE_DEFECT_LEDGER = 'defect_ledger';

    public const STATUS_PENDING = 'PENDING';
    public const STATUS_RUNNING = 'RUNNING';
    public const STATUS_SUCCESS = 'SUCCESS';
    public const STATUS_FAILED = 'FAILED';

    public const FILE_BIZ_TYPE = 'report_export';
    public const MAX_ROWS = 100000;
    public const DEFAULT_TIMEOUT_SECONDS = 180;
    public const MAX_TIMEOUT_SECONDS = 900;

    private const TYPE_ALIASES = [
        'inspection_summary' => self::TYPE_INSPECTION_SUMMARY,
        'inspection' => self::TYPE_INSPECTION_SUMMARY,
        'iqc' => self::TYPE_INSPECTION_SUMMARY,
        'inspection_report' => self::TYPE_INSPECTION_SUMMARY,
        'defect_ledger' => self::TYPE_DEFECT_LEDGER,
        'defect' => self::TYPE_DEFECT_LEDGER,
        'defects' => self::TYPE_DEFECT_LEDGER,
    ];

    public static function reportType(array $input): string
    {
        $value = trim((string) ($input['report_type'] ?? $input['module'] ?? ''));
        $type = self::TYPE_ALIASES[strtolower($value)] ?? null;
        if ($type === null) {
            throw new BusinessException(422, '报表类型必须为 inspection_summary 或 defect_ledger');
        }

        return $type;
    }

    public static function reportName(string $type): string
    {
        return [
            self::TYPE_INSPECTION_SUMMARY => '检验汇总报表',
            self::TYPE_DEFECT_LEDGER => '不良台账',
        ][$type] ?? '质量报表';
    }

    public static function dateRange(array $input): array
    {
        $end = trim((string) ($input['date_to'] ?? $input['end_date'] ?? ''));
        $start = trim((string) ($input['date_from'] ?? $input['start_date'] ?? ''));
        $end = $end === '' ? date('Y-m-d') : self::date($end, '结束日期');
        $start = $start === '' ? date('Y-m-01', strtotime($end)) : self::date($start, '开始日期');

        if ($start > $end) {
            throw new BusinessException(422, '开始日期不能晚于结束日期');
        }
        $days = (new DateTimeImmutable($start))->diff(new DateTimeImmutable($end))->days;
        if ($days > 366) {
            throw new BusinessException(422, '报表时间范围不能超过 366 天');
        }

        return [$start, $end];
    }

    public static function fileName(string $type, string $start, string $end): string
    {
        return sprintf('%s_%s-%s.xlsx', self::reportName($type), str_replace('-', '', $start), str_replace('-', '', $end));
    }

    public static function physicalPath(string $type): string
    {
        return '/storage/export/' . $type . '_' . date('YmdHis') . '_' . bin2hex(random_bytes(6)) . '.xlsx';
    }

    public static function optionalId(array $input, string $key, string $label): ?int
    {
        if (!array_key_exists($key, $input) || $input[$key] === '' || $input[$key] === null) {
            return null;
        }
        $value = filter_var($input[$key], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($value === false) {
            throw new BusinessException(422, $label . '必须为正整数');
        }

        return (int) $value;
    }

    public static function inspectionType(array $input): ?string
    {
        $value = strtoupper(trim((string) ($input['inspection_type'] ?? '')));
        if ($value === '') {
            return null;
        }
        if (!in_array($value, ['IQC', 'IPQC', 'FQC', 'OQC', 'FAI', 'PATROL'], true)) {
            throw new BusinessException(422, '检验类型不合法');
        }

        return $value;
    }

    private static function date(string $value, string $label): string
    {
        $parsed = DateTimeImmutable::createFromFormat('Y-m-d', $value);
        if (!$parsed || $parsed->format('Y-m-d') !== $value) {
            throw new BusinessException(422, $label . '格式必须为 YYYY-MM-DD');
        }

        return $value;
    }
}
