<?php

namespace app\service;

use app\exception\BusinessException;
use app\model\KpiTarget;
use app\model\QualityStat;
use DateTimeImmutable;
use think\db\Query;
use think\facade\Db;

class QualityStatService
{
    private const COMPLETED_ORDER_STATUSES = [3, 4];

    public function yieldStatistics(array $filters): array
    {
        [$start, $end] = $this->dateRange($filters);
        $period = $this->statType($filters['stat_type'] ?? QualityStatState::PERIOD_DAY);
        $dimType = $this->dimType($filters['dim_type'] ?? QualityStatState::DIM_OVERALL);
        $dimId = $this->dimId($filters['dim_id'] ?? null);
        $rows = $this->statRows($start, $end, $period, $dimType, $dimId);
        $this->attachDimensionNames($rows);
        $summary = $this->summarize($rows);

        return [
            'meta' => $this->meta($start, $end, $period, $dimType, $dimId),
            'summary' => $summary,
            'list' => $rows,
        ];
    }

    public function defectStatistics(array $filters): array
    {
        [$start, $end] = $this->dateRange($filters);
        $dimType = $this->dimType($filters['dim_type'] ?? QualityStatState::DIM_OVERALL);
        $dimId = $this->dimId($filters['dim_id'] ?? null);
        $base = $this->defectBaseQuery($start, $end, $dimType, $dimId);
        $totalQty = round((float) (clone $base)->sum('d.defect_qty'), 4);
        $rows = (clone $base)
            ->field(
                'd.defect_code_id, MAX(c.defect_code) AS defect_code, '
                . 'MAX(c.defect_name) AS defect_name, MAX(d.defect_desc) AS defect_desc, '
                . 'SUM(d.defect_qty) AS defect_qty, COUNT(d.id) AS record_count'
            )
            ->group('d.defect_code_id, d.defect_desc')
            ->orderRaw('SUM(d.defect_qty) DESC')
            ->limit(50)
            ->select()
            ->toArray();

        foreach ($rows as &$row) {
            $qty = round((float) $row['defect_qty'], 4);
            $row['defect_qty'] = $qty;
            $row['record_count'] = (int) $row['record_count'];
            $row['defect_name'] = $row['defect_name'] ?: ($row['defect_desc'] ?: '未分类不良');
            $row['defect_code'] = $row['defect_code'] ?: 'UNCLASSIFIED';
            $row['ratio'] = QualityStatState::rate($qty, $totalQty);
        }
        unset($row);

        $summary = $this->yieldStatistics([
            'start_date' => $start,
            'end_date' => $end,
            'stat_type' => $filters['stat_type'] ?? QualityStatState::PERIOD_DAY,
            'dim_type' => $dimType,
            'dim_id' => $dimId,
        ])['summary'];

        return [
            'meta' => $this->meta(
                $start,
                $end,
                $this->statType($filters['stat_type'] ?? QualityStatState::PERIOD_DAY),
                $dimType,
                $dimId
            ),
            'summary' => array_merge($summary, ['defect_detail_qty' => $totalQty]),
            'list' => $rows,
        ];
    }

    public function trend(array $filters): array
    {
        $result = $this->yieldStatistics($filters);
        $points = array_map(static function (array $row): array {
            return [
                'stat_date' => $row['stat_date'],
                'dim_type' => (int) $row['dim_type'],
                'dim_id' => $row['dim_id'],
                'dim_name' => $row['dim_name'],
                'inspect_qty' => $row['inspect_qty'],
                'pass_qty' => $row['pass_qty'],
                'defect_qty' => $row['defect_qty'],
                'yield_rate' => $row['yield_rate'],
                'defect_rate' => $row['defect_rate'],
            ];
        }, $result['list']);

        return [
            'meta' => $result['meta'],
            'summary' => $result['summary'],
            'list' => $points,
        ];
    }

    public function dashboard(array $filters, bool $includeFullKpis = false): array
    {
        $yield = $this->yieldStatistics($filters);
        $defect = $this->defectStatistics($filters);
        $trend = $this->trend($filters);
        [$kpiList, $kpiTotal] = $this->kpis($filters, 1, 100);
        $alerts = array_values(array_filter($kpiList, static function (array $item): bool {
            return in_array($item['status'], [QualityStatState::KPI_WARNING, QualityStatState::KPI_ALERT], true);
        }));
        $latest = QualityStat::whereNull('deleted_at')
            ->order('stat_date', 'desc')->order('id', 'desc')->value('stat_date');

        return [
            'meta' => $yield['meta'],
            'summary' => $yield['summary'],
            'trend' => $trend['list'],
            'top_defects' => $defect['list'],
            'defect_summary' => $defect['summary'],
            'kpis' => array_slice($kpiList, 0, 6),
            'alerts' => $alerts,
            'data_freshness' => [
                'latest_stat_date' => $latest,
                'generated_at' => date('Y-m-d H:i:s'),
                'source' => 'qms_quality_stat',
            ],
        ] + ($includeFullKpis ? ['kpi_list' => $kpiList, 'kpi_total' => $kpiTotal] : []);
    }

    public function kpis(array $filters, int $page, int $pageSize): array
    {
        [$start, $end] = $this->dateRange($filters);
        $query = KpiTarget::whereNull('deleted_at');
        $keyword = trim((string) ($filters['keyword'] ?? ''));
        if ($keyword !== '') {
            $query->where(function ($q) use ($keyword): void {
                $q->whereLike('kpi_code', '%' . $keyword . '%')
                    ->whereOr('kpi_name', 'like', '%' . $keyword . '%');
            });
        }
        if (isset($filters['dim_type']) && $filters['dim_type'] !== '') {
            $query->where('dim_type', (int) $filters['dim_type']);
        }
        if (isset($filters['status']) && $filters['status'] !== '' && in_array((string) $filters['status'], ['0', '1'], true)) {
            $query->where('status', (int) $filters['status']);
        }
        $period = trim((string) ($filters['kpi_period'] ?? $filters['period'] ?? ''));
        if ($period !== '') {
            if (strlen($period) > 16) {
                throw new BusinessException(422, 'KPI 周期不能超过 16 个字符');
            }
            $query->where('period', $period);
        }
        $rows = $query->order('dim_type')->order('id')->select()->toArray();
        $actuals = $this->kpiActualValues($start, $end);
        $ownerIds = array_values(array_unique(array_filter(array_map(
            static fn (array $row): int => (int) ($row['owner_id'] ?? 0),
            $rows
        ))));
        $owners = $ownerIds === [] ? [] : Db::name('user')->whereIn('id', $ownerIds)
            ->whereNull('deleted_at')->field('id,username,real_name')->select()->toArray();
        $ownerMap = array_column($owners, null, 'id');

        $list = [];
        foreach ($rows as $row) {
            $code = (string) $row['kpi_code'];
            $target = $this->nullableFloat($row['target_value']);
            $warn = $this->nullableFloat($row['warn_value']);
            $metric = $actuals[$code] ?? ['actual' => null, 'metric' => null, 'sample_size' => 0];
            $status = QualityStatState::kpiStatus($code, $metric['actual'], $target, $warn);
            $owner = $ownerMap[(int) ($row['owner_id'] ?? 0)] ?? [];
            $list[] = [
                'id' => (int) $row['id'],
                'kpi_code' => $code,
                'kpi_name' => $row['kpi_name'],
                'dim_type' => (int) $row['dim_type'],
                'dimension_name' => QualityStatState::dimensionName((int) $row['dim_type']),
                'target_value' => $target,
                'warn_value' => $warn,
                'current_value' => $metric['actual'],
                'metric' => $metric['metric'],
                'sample_size' => $metric['sample_size'],
                'period' => $row['period'],
                'owner_id' => $row['owner_id'],
                'owner_name' => $owner['real_name'] ?? ($owner['username'] ?? null),
                'direction' => QualityStatState::kpiDirection($code),
                'status' => $status,
                'status_text' => $this->kpiStatusText($status),
            ];
        }

        $statusFilter = strtoupper(trim((string) ($filters['status'] ?? '')));
        if ($statusFilter !== '' && !in_array($statusFilter, ['1', '0'], true)) {
            if (
                !in_array($statusFilter, [
                QualityStatState::KPI_OK,
                QualityStatState::KPI_WARNING,
                QualityStatState::KPI_ALERT,
                QualityStatState::KPI_NO_DATA,
                ], true)
            ) {
                throw new BusinessException(422, 'KPI 状态只能为 OK、WARNING、ALERT 或 NO_DATA');
            }
            $list = array_values(array_filter($list, static fn (array $item): bool => $item['status'] === $statusFilter));
        }
        $total = count($list);
        $list = array_slice($list, ($page - 1) * $pageSize, $pageSize);

        return [$list, $total, $this->meta($start, $end, null, null, null)];
    }

    public function precompute(string $date, ?int $operatorId = null): array
    {
        $date = $this->requiredDate($date, '统计日期');
        $day = new DateTimeImmutable($date);
        $weekStart = QualityStatState::weekStart($date);
        $monthStart = QualityStatState::monthStart($date);
        $periods = [
            [
                'stat_type' => QualityStatState::PERIOD_DAY,
                'stat_date' => $date,
                'start' => $date,
                'end' => $date,
            ],
            [
                'stat_type' => QualityStatState::PERIOD_WEEK,
                'stat_date' => $weekStart,
                'start' => $weekStart,
                'end' => (new DateTimeImmutable($weekStart))->modify('+6 days')->format('Y-m-d'),
            ],
            [
                'stat_type' => QualityStatState::PERIOD_MONTH,
                'stat_date' => $monthStart,
                'start' => $monthStart,
                'end' => $day->modify('last day of this month')->format('Y-m-d'),
            ],
        ];

        $saved = [];
        foreach ($periods as $period) {
            $saved[] = Db::transaction(function () use ($period, $operatorId): array {
                $activeIds = Db::name('quality_stat')
                    ->where('stat_date', $period['stat_date'])
                    ->where('stat_type', $period['stat_type'])
                    ->whereNull('deleted_at')
                    ->column('id');
                if ($activeIds !== []) {
                    Db::name('quality_stat')->whereIn('id', $activeIds)->update([
                        'deleted_at' => date('Y-m-d H:i:s'),
                        'updated_by' => $operatorId,
                    ]);
                }

                $rows = $this->buildStatRows(
                    $period['start'],
                    $period['end'],
                    $period['stat_type'],
                    $period['stat_date']
                );
                $now = date('Y-m-d H:i:s');
                foreach ($rows as &$row) {
                    $row['created_by'] = $operatorId;
                    $row['updated_by'] = $operatorId;
                    $row['created_at'] = $now;
                    $row['updated_at'] = $now;
                }
                unset($row);
                if ($rows !== []) {
                    Db::name('quality_stat')->insertAll($rows);
                }

                return [
                    'stat_type' => $period['stat_type'],
                    'stat_date' => $period['stat_date'],
                    'start_date' => $period['start'],
                    'end_date' => $period['end'],
                    'generated_rows' => count($rows),
                ];
            });
        }

        return [
            'date' => $date,
            'periods' => $saved,
            'generated_rows' => array_sum(array_column($saved, 'generated_rows')),
        ];
    }

    private function statRows(
        string $start,
        string $end,
        int $period,
        int $dimType,
        ?int $dimId
    ): array {
        $query = QualityStat::whereNull('deleted_at')
            ->whereBetween('stat_date', [$start, $end])
            ->where('stat_type', $period)
            ->where('dim_type', $dimType);
        if ($dimId !== null) {
            $query->where('dim_id', $dimId);
        }
        $rows = $query->order('stat_date')->order('dim_id')->order('id')->select()->toArray();
        foreach ($rows as &$row) {
            $normalized = QualityStatState::quantities(
                (float) ($row['inspect_qty'] ?? 0),
                (float) ($row['defect_qty'] ?? 0)
            );
            foreach ($normalized as $field => $value) {
                $row[$field] = $value;
            }
            $row['stat_type'] = (int) $row['stat_type'];
            $row['dim_type'] = (int) $row['dim_type'];
            $row['dim_id'] = $row['dim_id'] === null ? null : (int) $row['dim_id'];
            $row['period_name'] = QualityStatState::periodName((int) $row['stat_type']);
        }
        unset($row);

        return $rows;
    }

    private function summarize(array $rows): array
    {
        $inspect = 0.0;
        $defect = 0.0;
        foreach ($rows as $row) {
            $inspect += (float) $row['inspect_qty'];
            $defect += (float) $row['defect_qty'];
        }
        $summary = QualityStatState::quantities($inspect, $defect);
        $summary['record_count'] = count($rows);
        $summary['data_status'] = $rows === [] ? 'NO_DATA' : 'READY';

        return $summary;
    }

    private function attachDimensionNames(array &$rows): void
    {
        $ids = [QualityStatState::DIM_PRODUCT => [], QualityStatState::DIM_PROCESS => [], QualityStatState::DIM_SUPPLIER => []];
        foreach ($rows as $row) {
            $dimType = (int) $row['dim_type'];
            $dimId = (int) ($row['dim_id'] ?? 0);
            if ($dimId > 0 && isset($ids[$dimType])) {
                $ids[$dimType][] = $dimId;
            }
        }
        $maps = [];
        $definitions = [
            QualityStatState::DIM_PRODUCT => ['product', 'product_code', 'product_name'],
            QualityStatState::DIM_PROCESS => ['process', 'process_code', 'process_name'],
            QualityStatState::DIM_SUPPLIER => ['supplier', 'supplier_code', 'supplier_name'],
        ];
        foreach ($definitions as $dimType => [$table, $codeField, $nameField]) {
            $dimIds = array_values(array_unique($ids[$dimType]));
            $maps[$dimType] = [];
            if ($dimIds === []) {
                continue;
            }
            $dimensionRows = Db::name($table)->whereIn('id', $dimIds)->whereNull('deleted_at')
                ->field('id,' . $codeField . ' AS code,' . $nameField . ' AS name')->select()->toArray();
            foreach ($dimensionRows as $dimension) {
                $maps[$dimType][(int) $dimension['id']] = [
                    'code' => $dimension['code'],
                    'name' => $dimension['name'],
                ];
            }
        }

        foreach ($rows as &$row) {
            $dimType = (int) $row['dim_type'];
            $dimId = (int) ($row['dim_id'] ?? 0);
            $dimension = $maps[$dimType][$dimId] ?? [];
            $row['dimension_name'] = QualityStatState::dimensionName($dimType);
            $row['dimension_code'] = $dimension['code'] ?? null;
            $row['dim_name'] = $dimType === QualityStatState::DIM_OVERALL
                ? '整体'
                : ($dimension['name'] ?? ('对象#' . $dimId));
        }
        unset($row);
    }

    private function defectBaseQuery(string $start, string $end, int $dimType, ?int $dimId): Query
    {
        $query = Db::name('defect_record')->alias('d')
            ->join('inspection_order o', 'o.id = d.order_id')
            ->leftJoin('defect_code c', 'c.id = d.defect_code_id')
            ->leftJoin('incoming_lot l', 'l.id = o.lot_id')
            ->whereNull('d.deleted_at')
            ->whereNull('o.deleted_at')
            ->whereNotNull('o.inspect_date')
            ->whereIn('o.status', self::COMPLETED_ORDER_STATUSES)
            ->whereBetween('o.inspect_date', [$start, $end]);
        if ($dimId !== null) {
            if ($dimType === QualityStatState::DIM_PRODUCT) {
                $query->where('o.product_id', $dimId);
            } elseif ($dimType === QualityStatState::DIM_PROCESS) {
                $query->where('o.process_id', $dimId);
            } elseif ($dimType === QualityStatState::DIM_SUPPLIER) {
                $query->where('l.supplier_id', $dimId);
            }
        }

        return $query;
    }

    private function kpiActualValues(string $start, string $end): array
    {
        $quality = $this->yieldStatistics([
            'start_date' => $start,
            'end_date' => $end,
            'stat_type' => QualityStatState::PERIOD_DAY,
            'dim_type' => QualityStatState::DIM_OVERALL,
        ])['summary'];

        $complaintQuery = Db::name('complaint')->whereNull('deleted_at')
            ->whereBetween('complaint_date', [$start, $end]);
        $complaintTotal = (clone $complaintQuery)->count();
        $complaintReplied = (int) (clone $complaintQuery)->whereIn('status', [3, 4])->count();
        $complaintRate = $complaintTotal > 0 ? QualityStatState::rate($complaintReplied, $complaintTotal) : null;

        $reportQuery = Db::name('8d_report')->whereNull('deleted_at')
            ->whereBetween('created_at', [$start . ' 00:00:00', $end . ' 23:59:59']);
        $reportTotal = (clone $reportQuery)->count();
        $reportClosed = (int) (clone $reportQuery)->where('status', 3)->count();
        $reportRate = $reportTotal > 0 ? QualityStatState::rate($reportClosed, $reportTotal) : null;

        $assessQuery = Db::name('supplier_assess')->whereNull('deleted_at')
            ->whereBetween('assess_date', [$start, $end]);
        $assessTotal = (clone $assessQuery)->count();
        $assessPass = (int) (clone $assessQuery)->where('grade', '<>', 'D')->count();
        $supplierRate = $assessTotal > 0 ? QualityStatState::rate($assessPass, $assessTotal) : null;

        return [
            'YIELD_RATE' => [
                'actual' => $quality['data_status'] === 'READY' ? (float) $quality['yield_rate'] : null,
                'metric' => 'qms_quality_stat.yield_rate',
                'sample_size' => (int) $quality['inspect_qty'],
            ],
            'DEFECT_RATE' => [
                'actual' => $quality['data_status'] === 'READY' ? (float) $quality['defect_rate'] : null,
                'metric' => 'qms_quality_stat.defect_rate',
                'sample_size' => (int) $quality['inspect_qty'],
            ],
            'COMPLAINT_TIMELY' => [
                'actual' => $complaintRate,
                'metric' => '已回复或关闭客诉 / 客诉总数',
                'sample_size' => $complaintTotal,
            ],
            'EIGHT_D_CLOSE' => [
                'actual' => $reportRate,
                'metric' => '已关闭 8D / 8D 报告总数',
                'sample_size' => $reportTotal,
            ],
            'SUPPLIER_PASS' => [
                'actual' => $supplierRate,
                'metric' => '非 D 级考核 / 供应商考核总数',
                'sample_size' => $assessTotal,
            ],
        ];
    }

    private function buildStatRows(string $start, string $end, int $period, string $statDate): array
    {
        $rows = [];
        $rows[] = $this->statRow(
            $period,
            $statDate,
            QualityStatState::DIM_OVERALL,
            null,
            $this->aggregateOverall($start, $end)
        );
        foreach (
            [
            QualityStatState::DIM_PRODUCT,
            QualityStatState::DIM_PROCESS,
            QualityStatState::DIM_SUPPLIER,
            ] as $dimType
        ) {
            foreach ($this->aggregateByDimension($start, $end, $dimType) as $aggregate) {
                $rows[] = $this->statRow(
                    $period,
                    $statDate,
                    $dimType,
                    (int) $aggregate['dim_id'],
                    $aggregate
                );
            }
        }

        return $rows;
    }

    private function statRow(
        int $period,
        string $statDate,
        int $dimType,
        ?int $dimId,
        array $aggregate
    ): array {
        $quantities = QualityStatState::quantities(
            (float) ($aggregate['inspect_qty'] ?? 0),
            (float) ($aggregate['defect_qty'] ?? 0)
        );

        return array_merge([
            'stat_date' => $statDate,
            'stat_type' => $period,
            'dim_type' => $dimType,
            'dim_id' => $dimId,
        ], $quantities, ['remark' => null]);
    }

    private function aggregateOverall(string $start, string $end): array
    {
        return (array) $this->orderBaseQuery($start, $end)
            ->field('COALESCE(SUM(CASE WHEN o.sample_qty > 0 THEN o.sample_qty ELSE o.order_qty END), 0) AS inspect_qty, '
                . 'COALESCE(SUM(d.defect_qty), 0) AS defect_qty')
            ->find();
    }

    private function aggregateByDimension(string $start, string $end, int $dimType): array
    {
        $query = $this->orderBaseQuery($start, $end);
        if ($dimType === QualityStatState::DIM_PRODUCT) {
            $query->whereNotNull('o.product_id')->where('o.product_id', '>', 0)
                ->field('o.product_id AS dim_id, '
                    . 'COALESCE(SUM(CASE WHEN o.sample_qty > 0 THEN o.sample_qty ELSE o.order_qty END), 0) AS inspect_qty, '
                    . 'COALESCE(SUM(d.defect_qty), 0) AS defect_qty')
                ->group('o.product_id');
        } elseif ($dimType === QualityStatState::DIM_PROCESS) {
            $query->whereNotNull('o.process_id')->where('o.process_id', '>', 0)
                ->field('o.process_id AS dim_id, '
                    . 'COALESCE(SUM(CASE WHEN o.sample_qty > 0 THEN o.sample_qty ELSE o.order_qty END), 0) AS inspect_qty, '
                    . 'COALESCE(SUM(d.defect_qty), 0) AS defect_qty')
                ->group('o.process_id');
        } else {
            $query->leftJoin('incoming_lot l', 'l.id = o.lot_id')
                ->where('o.inspection_type', 'IQC')
                ->whereNotNull('l.supplier_id')->where('l.supplier_id', '>', 0)
                ->field('l.supplier_id AS dim_id, '
                    . 'COALESCE(SUM(CASE WHEN o.sample_qty > 0 THEN o.sample_qty ELSE o.order_qty END), 0) AS inspect_qty, '
                    . 'COALESCE(SUM(d.defect_qty), 0) AS defect_qty')
                ->group('l.supplier_id');
        }

        return $query->order('dim_id')->select()->toArray();
    }

    private function orderBaseQuery(string $start, string $end): Query
    {
        return Db::name('inspection_order')->alias('o')
            ->leftJoin('defect_record d', 'd.order_id = o.id AND d.deleted_at IS NULL')
            ->whereNull('o.deleted_at')
            ->whereNotNull('o.inspect_date')
            ->whereIn('o.status', self::COMPLETED_ORDER_STATUSES)
            ->whereBetween('o.inspect_date', [$start, $end]);
    }

    private function dateRange(array $filters): array
    {
        $end = trim((string) ($filters['end_date'] ?? ''));
        $start = trim((string) ($filters['start_date'] ?? ''));
        $end = $end === '' ? date('Y-m-d') : $this->requiredDate($end, '结束日期');
        $start = $start === '' ? (new DateTimeImmutable($end))->modify('-29 days')->format('Y-m-d') : $this->requiredDate($start, '开始日期');
        if ($start > $end) {
            throw new BusinessException(422, '开始日期不能晚于结束日期');
        }
        $days = (new DateTimeImmutable($start))->diff(new DateTimeImmutable($end))->days;
        if ($days > 366) {
            throw new BusinessException(422, '统计时间范围不能超过 366 天');
        }

        return [$start, $end];
    }

    private function meta(string $start, string $end, ?int $period, ?int $dimType, ?int $dimId): array
    {
        return [
            'start_date' => $start,
            'end_date' => $end,
            'stat_type' => $period,
            'period_name' => $period === null ? null : QualityStatState::periodName($period),
            'dim_type' => $dimType,
            'dimension_name' => $dimType === null ? null : QualityStatState::dimensionName($dimType),
            'dim_id' => $dimId,
        ];
    }

    private function statType(mixed $value): int
    {
        $type = (int) $value;
        if (
            !in_array($type, [
            QualityStatState::PERIOD_DAY,
            QualityStatState::PERIOD_WEEK,
            QualityStatState::PERIOD_MONTH,
            ], true)
        ) {
            throw new BusinessException(422, '统计周期只能按日、周或月');
        }

        return $type;
    }

    private function dimType(mixed $value): int
    {
        $type = (int) $value;
        if (
            !in_array($type, [
            QualityStatState::DIM_OVERALL,
            QualityStatState::DIM_PRODUCT,
            QualityStatState::DIM_PROCESS,
            QualityStatState::DIM_SUPPLIER,
            ], true)
        ) {
            throw new BusinessException(422, '统计维度只能为整体、产品、工序或供应商');
        }

        return $type;
    }

    private function dimId(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        $id = (int) $value;
        if ($id <= 0) {
            throw new BusinessException(422, '维度对象 ID 必须为正整数');
        }

        return $id;
    }

    private function requiredDate(string $value, string $label): string
    {
        $date = trim($value);
        $parsed = DateTimeImmutable::createFromFormat('Y-m-d', $date);
        if (!$parsed || $parsed->format('Y-m-d') !== $date) {
            throw new BusinessException(422, $label . '格式必须为 YYYY-MM-DD');
        }

        return $date;
    }

    private function nullableFloat(mixed $value): ?float
    {
        return $value === null || $value === '' ? null : (float) $value;
    }

    private function kpiStatusText(string $status): string
    {
        return [
            QualityStatState::KPI_OK => '达标',
            QualityStatState::KPI_WARNING => '接近预警',
            QualityStatState::KPI_ALERT => '已预警',
            QualityStatState::KPI_NO_DATA => '暂无数据',
        ][$status] ?? $status;
    }
}
