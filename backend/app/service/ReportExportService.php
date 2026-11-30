<?php

namespace app\service;

use app\common\XlsxExporter;
use app\exception\BusinessException;
use think\db\Query;
use think\facade\Db;
use think\facade\Log;
use Throwable;

class ReportExportService
{
    public function create(array $input, int $userId): array
    {
        $reportType = ReportExportState::reportType($input);
        [$startDate, $endDate] = ReportExportState::dateRange($input);
        $filters = [
            'report_type' => $reportType,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'inspection_type' => ReportExportState::inspectionType($input),
            'product_id' => ReportExportState::optionalId($input, 'product_id', '产品 ID'),
            'process_id' => ReportExportState::optionalId($input, 'process_id', '工序 ID'),
            'supplier_id' => ReportExportState::optionalId($input, 'supplier_id', '供应商 ID'),
        ];
        $fileName = ReportExportState::fileName($reportType, $startDate, $endDate);
        $relativePath = ReportExportState::physicalPath($reportType);
        $fileId = (int) Db::name('file')->insertGetId([
            'biz_type' => ReportExportState::FILE_BIZ_TYPE,
            'file_name' => $fileName,
            'file_path' => $relativePath,
            'file_size' => 0,
            'file_ext' => 'xlsx',
            'mime_type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'uploader_id' => $userId,
            'created_by' => $userId,
            'updated_by' => $userId,
        ]);

        $task = [
            'task_id' => $fileId,
            'status' => ReportExportState::STATUS_PENDING,
            'report_type' => $reportType,
            'file_name' => $fileName,
            'file_path' => $relativePath,
            'filters' => $filters,
            'requested_by' => $userId,
            'created_at' => time(),
            'updated_at' => time(),
            'started_at' => null,
            'completed_at' => null,
            'row_count' => 0,
            'error_message' => null,
        ];
        $this->storeTask($fileId, $task);

        if (!(new ReportExportDispatcher())->dispatch($fileId)) {
            $this->run($fileId);
        }

        return $this->getStatus($fileId, $userId);
    }

    public function getStatus(int $fileId, int $userId): array
    {
        if ($fileId <= 0) {
            throw new BusinessException(422, '任务 ID 必须为正整数');
        }
        $task = $this->readTask($fileId);
        if ($task === null || (int) ($task['requested_by'] ?? 0) !== $userId) {
            throw new BusinessException(4004, '导出任务不存在');
        }

        $elapsed = max(0, time() - (int) ($task['created_at'] ?? time()));
        if (
            in_array($task['status'], [ReportExportState::STATUS_PENDING, ReportExportState::STATUS_RUNNING], true)
            && $elapsed > ReportExportState::MAX_TIMEOUT_SECONDS
        ) {
            $task = $this->updateTask($fileId, [
                'status' => ReportExportState::STATUS_FAILED,
                'error_message' => '导出任务超过 900 秒未完成',
                'completed_at' => time(),
            ]);
        }

        $status = (string) $task['status'];
        return [
            'task_id' => $fileId,
            'status' => $status,
            'ready' => $status === ReportExportState::STATUS_SUCCESS,
            'report_type' => $task['report_type'],
            'file_path' => $task['file_path'],
            'file_name' => $task['file_name'],
            'row_count' => (int) ($task['row_count'] ?? 0),
            'error_message' => $task['error_message'] ?? null,
            'elapsed_seconds' => $elapsed,
            'client_wait_seconds' => ReportExportState::DEFAULT_TIMEOUT_SECONDS,
            'timeout_seconds' => ReportExportState::MAX_TIMEOUT_SECONDS,
        ];
    }

    public function run(int $fileId): bool
    {
        @set_time_limit(ReportExportState::MAX_TIMEOUT_SECONDS);
        ignore_user_abort(true);
        $task = $this->readTask($fileId);
        if ($task === null) {
            return false;
        }
        if (($task['status'] ?? '') === ReportExportState::STATUS_SUCCESS) {
            return true;
        }

        $task = $this->updateTask($fileId, [
            'status' => ReportExportState::STATUS_RUNNING,
            'started_at' => time(),
            'error_message' => null,
        ]);
        try {
            $data = $this->buildReport((string) $task['report_type'], (array) $task['filters']);
            $target = $this->publicFile($this->appRoot(), (string) $task['file_path']);
            $this->ensureDirectory(dirname($target));
            $size = (new XlsxExporter())->write(
                $target,
                ReportExportState::reportName((string) $task['report_type']),
                $data['headers'],
                $data['rows']
            );
            Db::name('file')->where('id', $fileId)->where('deleted_at', null)->update([
                'file_size' => $size,
                'updated_by' => (int) $task['requested_by'],
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
            $this->updateTask($fileId, [
                'status' => ReportExportState::STATUS_SUCCESS,
                'row_count' => count($data['rows']),
                'completed_at' => time(),
            ]);

            return true;
        } catch (Throwable $exception) {
            Log::error('Report export failed: ' . $exception->getMessage(), ['file_id' => $fileId]);
            $this->updateTask($fileId, [
                'status' => ReportExportState::STATUS_FAILED,
                'error_message' => mb_substr($exception->getMessage(), 0, 500),
                'completed_at' => time(),
            ]);

            return false;
        }
    }

    private function buildReport(string $reportType, array $filters): array
    {
        if ($reportType === ReportExportState::TYPE_INSPECTION_SUMMARY) {
            return $this->inspectionSummary($filters);
        }
        if ($reportType === ReportExportState::TYPE_DEFECT_LEDGER) {
            return $this->defectLedger($filters);
        }

        throw new BusinessException(422, '不支持的报表类型');
    }

    private function applyInspectionFilters(Query $query, array $filters): void
    {
        if (!empty($filters['inspection_type'])) {
            $query->where('o.inspection_type', $filters['inspection_type']);
        }
        if (!empty($filters['product_id'])) {
            $query->where('o.product_id', (int) $filters['product_id']);
        }
        if (!empty($filters['process_id'])) {
            $query->where('o.process_id', (int) $filters['process_id']);
        }
        if (!empty($filters['supplier_id'])) {
            $query->where('l.supplier_id', (int) $filters['supplier_id']);
        }
    }

    private function assertRowLimit(int $count): void
    {
        if ($count > ReportExportState::MAX_ROWS) {
            throw new BusinessException(422, '报表超过 100000 行，请缩小日期范围后重试');
        }
    }

    private function inspectionSummary(array $filters): array
    {
        $query = Db::name('inspection_order')->alias('o')
            ->leftJoin('product p', 'p.id = o.product_id AND p.deleted_at IS NULL')
            ->leftJoin('material m', 'm.id = o.material_id AND m.deleted_at IS NULL')
            ->leftJoin('process pr', 'pr.id = o.process_id AND pr.deleted_at IS NULL')
            ->leftJoin('incoming_lot l', 'l.id = o.lot_id AND l.deleted_at IS NULL')
            ->leftJoin('supplier s', 's.id = l.supplier_id AND s.deleted_at IS NULL')
            ->leftJoin('user u', 'u.id = o.inspector_id AND u.deleted_at IS NULL')
            ->whereNull('o.deleted_at')
            ->whereBetween('o.inspect_date', [$filters['start_date'], $filters['end_date']]);
        $this->applyInspectionFilters($query, $filters);
        $this->assertRowLimit((int) (clone $query)->count());

        $orders = $query->field(
            'o.id,o.order_no,o.inspection_type,o.work_order_no,'
            . 'p.product_code,p.product_name,m.material_code,m.material_name,'
            . 'pr.process_name,s.supplier_name,o.order_qty,o.sample_qty,o.inspect_date,'
            . 'u.real_name AS inspector_name,o.status,o.result,o.remark'
        )->order('o.inspect_date', 'asc')->order('o.id', 'asc')->select()->toArray();

        $defectQuantities = [];
        $orderIds = array_map(static fn(array $row): int => (int) $row['id'], $orders);
        foreach (array_chunk($orderIds, 500) as $ids) {
            $defects = Db::name('defect_record')->whereIn('order_id', $ids)
                ->whereNull('deleted_at')->field('order_id,SUM(defect_qty) AS defect_qty')
                ->group('order_id')->select()->toArray();
            foreach ($defects as $defect) {
                $defectQuantities[(int) $defect['order_id']] = (float) $defect['defect_qty'];
            }
        }

        $rows = array_map(function (array $row) use ($defectQuantities): array {
            return [
                $row['order_no'],
                $row['inspection_type'],
                $row['work_order_no'] ?: '-',
                $row['product_code'] ?: '-',
                $row['product_name'] ?: '-',
                $row['material_code'] ?: '-',
                $row['material_name'] ?: '-',
                $row['process_name'] ?: '-',
                $row['supplier_name'] ?: '-',
                (float) $row['order_qty'],
                (float) $row['sample_qty'],
                $defectQuantities[(int) $row['id']] ?? 0.0,
                $row['inspect_date'],
                $row['inspector_name'] ?: '-',
                $this->inspectionStatusName((int) $row['status']),
                $this->inspectionResultName($row['result']),
                $row['remark'] ?: '',
            ];
        }, $orders);

        return [
            'headers' => [
                '检验单号', '检验类型', '工单号', '产品编码', '产品名称', '物料编码', '物料名称',
                '工序', '供应商', '送检数量', '抽样数量', '不良数量', '检验日期', '检验员', '状态', '判定', '备注',
            ],
            'rows' => $rows,
        ];
    }

    private function defectLedger(array $filters): array
    {
        $query = Db::name('defect_record')->alias('d')
            ->join('inspection_order o', 'o.id = d.order_id AND o.deleted_at IS NULL')
            ->leftJoin('defect_code c', 'c.id = d.defect_code_id AND c.deleted_at IS NULL')
            ->leftJoin('product p', 'p.id = o.product_id AND p.deleted_at IS NULL')
            ->leftJoin('material m', 'm.id = o.material_id AND m.deleted_at IS NULL')
            ->leftJoin('process pr', 'pr.id = o.process_id AND pr.deleted_at IS NULL')
            ->leftJoin('incoming_lot l', 'l.id = o.lot_id AND l.deleted_at IS NULL')
            ->leftJoin('supplier s', 's.id = l.supplier_id AND s.deleted_at IS NULL')
            ->leftJoin('user handler', 'handler.id = d.handler_id AND handler.deleted_at IS NULL')
            ->whereNull('d.deleted_at')
            ->whereBetween('o.inspect_date', [$filters['start_date'], $filters['end_date']]);
        $this->applyInspectionFilters($query, $filters);
        $this->assertRowLimit((int) (clone $query)->count());

        $records = $query->field(
            'd.id,d.defect_qty,d.defect_desc,d.severity,d.status,d.created_at,'
            . 'c.defect_code,c.defect_name,o.order_no,o.inspection_type,o.work_order_no,'
            . 'p.product_code,p.product_name,m.material_code,m.material_name,pr.process_name,'
            . 's.supplier_name,handler.real_name AS handler_name'
        )->order('o.inspect_date', 'asc')->order('d.id', 'asc')->select()->toArray();

        $rows = array_map(static function (array $row): array {
            return [
                (int) $row['id'],
                $row['order_no'],
                $row['inspection_type'],
                $row['work_order_no'] ?: '-',
                $row['product_code'] ?: '-',
                $row['product_name'] ?: '-',
                $row['material_code'] ?: '-',
                $row['material_name'] ?: '-',
                $row['process_name'] ?: '-',
                $row['supplier_name'] ?: '-',
                $row['defect_code'] ?: 'UNCLASSIFIED',
                $row['defect_name'] ?: ($row['defect_desc'] ?: '未分类不良'),
                (float) $row['defect_qty'],
                self::severityName((int) $row['severity']),
                self::defectStatusName((int) $row['status']),
                $row['handler_name'] ?: '-',
                $row['defect_desc'] ?: '',
                $row['created_at'],
            ];
        }, $records);

        return [
            'headers' => [
                '不良记录ID', '检验单号', '检验类型', '工单号', '产品编码', '产品名称', '物料编码', '物料名称',
                '工序', '供应商', '不良代码', '不良名称', '不良数量', '严重度', '处理状态', '责任人', '不良描述', '登记时间',
            ],
            'rows' => $rows,
        ];
    }

    private function inspectionStatusName(int $status): string
    {
        return [1 => '待检', 2 => '检验中', 3 => '已完成', 4 => '已关闭'][$status] ?? '未知';
    }

    private function inspectionResultName(mixed $result): string
    {
        if ($result === null || $result === '') {
            return '待判定';
        }

        return [1 => '合格', 2 => '不合格', 3 => '让步'][(int) $result] ?? '未知';
    }

    private static function severityName(int $severity): string
    {
        return [1 => '轻微', 2 => '严重', 3 => '致命'][$severity] ?? '未知';
    }

    private static function defectStatusName(int $status): string
    {
        return [1 => '待处理', 2 => '处理中', 3 => '已关闭'][$status] ?? '未知';
    }

    private function appRoot(): string
    {
        return dirname(__DIR__, 2) . DIRECTORY_SEPARATOR;
    }

    private function taskPath(int $fileId): string
    {
        return $this->appRoot() . 'storage' . DIRECTORY_SEPARATOR . 'report-exports'
            . DIRECTORY_SEPARATOR . $fileId . '.json';
    }

    private function readTask(int $fileId): ?array
    {
        $path = $this->taskPath($fileId);
        if (!is_file($path)) {
            return null;
        }
        $content = file_get_contents($path);
        $task = json_decode((string) $content, true);
        return is_array($task) ? $task : null;
    }

    private function storeTask(int $fileId, array $task): void
    {
        $path = $this->taskPath($fileId);
        $this->ensureDirectory(dirname($path));
        $temp = $path . '.tmp';
        $json = json_encode($task, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        if ($json === false || file_put_contents($temp, $json, LOCK_EX) === false) {
            throw new BusinessException(500, '导出任务创建失败');
        }
        if (!@rename($temp, $path)) {
            @unlink($temp);
            throw new BusinessException(500, '导出任务保存失败');
        }
    }

    private function updateTask(int $fileId, array $changes): array
    {
        $task = $this->readTask($fileId);
        if ($task === null) {
            throw new BusinessException(4004, '导出任务不存在');
        }
        $task = array_merge($task, $changes, ['updated_at' => time()]);
        $this->storeTask($fileId, $task);
        return $task;
    }

    private function publicFile(string $root, string $relativePath): string
    {
        return $root . 'public' . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
    }

    private function ensureDirectory(string $directory): void
    {
        if (is_dir($directory)) {
            return;
        }
        if (!mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new BusinessException(500, '导出目录创建失败');
        }
    }
}
