<?php

namespace app\service;

use app\exception\BusinessException;
use app\model\LabSample;
use app\model\TestResult;
use app\model\TestTask;
use DateTimeImmutable;
use think\facade\Db;

class LabTaskService
{
    private const STATUS_NAMES = [
        TestTaskState::PENDING => '待测',
        TestTaskState::TESTING => '测试中',
        TestTaskState::FINISHED => '已完成',
    ];

    public function list(array $filters, int $page, int $pageSize): array
    {
        $query = Db::name('test_task')->alias('t')
            ->leftJoin('lab_sample s', 's.id = t.sample_id AND s.deleted_at IS NULL')
            ->leftJoin('user u', 'u.id = s.created_by AND u.deleted_at IS NULL')
            ->whereNull('t.deleted_at')->field('t.*');
        (new DataScopeService())->apply($query, 'u.dept_id', 's.created_by');
        foreach (['id', 'sample_id', 'tester_id', 'status'] as $field) {
            if (isset($filters[$field]) && $filters[$field] !== '') {
                $query->where('t.' . $field, (int) $filters[$field]);
            }
        }
        $testType = trim((string) ($filters['test_type'] ?? ''));
        if ($testType !== '') {
            $query->where('t.test_type', $testType);
        }
        $keyword = trim((string) ($filters['keyword'] ?? ''));
        if ($keyword !== '') {
            $query->where(function ($q) use ($keyword): void {
                $q->whereLike('t.task_no', '%' . $keyword . '%')
                    ->whereOr('t.standard_ref', 'like', '%' . $keyword . '%')
                    ->whereOr('t.test_condition', 'like', '%' . $keyword . '%')
                    ->whereOr('t.conclusion', 'like', '%' . $keyword . '%');
            });
        }
        foreach (['date_from' => '>=', 'date_to' => '<='] as $field => $operator) {
            $value = trim((string) ($filters[$field] ?? ''));
            if ($value !== '') {
                $query->where('t.plan_start', $operator, $this->requiredDate($value, '计划开始日期'));
            }
        }

        $total = (clone $query)->count();
        $rows = $query->order('t.id', 'desc')->page($page, $pageSize)->select()->toArray();
        $this->attachMetadata($rows);

        return [$rows, $total];
    }

    public function create(array $data, int $operatorId): array
    {
        $number = $this->nullableText($data['task_no'] ?? null, '任务编号', 64);
        $type = $this->requiredText($data['test_type'] ?? null, '测试类型', 32);
        $sampleId = (int) ($data['sample_id'] ?? 0);
        $start = $this->requiredDate(trim((string) ($data['plan_start'] ?? '')), '计划开始日期');
        $end = $this->requiredDate(trim((string) ($data['plan_end'] ?? '')), '计划结束日期');
        if ($end < $start) {
            throw new BusinessException(422, '计划结束日期不能早于开始日期');
        }
        $standard = $this->nullableText($data['standard_ref'] ?? null, '依据标准', 128);
        $condition = $this->nullableText($data['test_condition'] ?? null, '测试条件', 255);
        $id = Db::transaction(function () use ($sampleId, $operatorId, $number, $type, $start, $end, $standard, $condition): int {
            $sample = LabSample::where('id', $sampleId)->whereNull('deleted_at')->lock(true)->find();
            if (!$sample || !(new DataScopeService())->canAccessOwner((int) $sample->created_by)) {
                throw new BusinessException(4004, '样品不存在');
            }
            if (!in_array((int) $sample->status, [LabSampleState::PENDING, LabSampleState::TESTING], true)) {
                throw new BusinessException(4009, '只有待检或测试中的样品可以安排测试');
            }
            if ($number !== null && Db::name('test_task')->where('task_no', $number)->find()) {
                throw new BusinessException(422, '任务编号已存在');
            }
            $task = TestTask::create([
                'task_no' => $number ?? (new CodeRuleService())->next('TEST'),
                'sample_id' => $sampleId,
                'test_type' => $type,
                'plan_start' => $start,
                'plan_end' => $end,
                'standard_ref' => $standard,
                'test_condition' => $condition,
                'tester_id' => $operatorId,
                'status' => TestTaskState::PENDING,
                'created_by' => $operatorId,
                'updated_by' => $operatorId,
            ]);
            LabSample::where('id', $sampleId)->update(['status' => LabSampleState::TESTING, 'updated_by' => $operatorId]);
            return (int) $task->id;
        });

        return $this->detail($id);
    }

    public function finish(array $data, int $operatorId): array
    {
        $id = (int) ($data['id'] ?? 0);
        if ($id <= 0) {
            throw new BusinessException(422, '测试任务 ID 不能为空');
        }
        $conclusion = $this->requiredText($data['conclusion'] ?? null, '测试结论', 255);
        $reportFileId = (int) ($data['report_file_id'] ?? 0) ?: null;
        if ($reportFileId !== null) {
            (new FileService())->assertAttachable($reportFileId, '测试报告文件');
        }
        $results = $this->normalizeResults($data['results'] ?? null);
        $sampleId = TestTask::where('id', $id)->value('sample_id');
        if ($sampleId === null) {
            throw new BusinessException(4004, '测试任务不存在');
        }

        Db::transaction(function () use ($id, $sampleId, $conclusion, $reportFileId, $results, $operatorId): void {
            // Task creation and completion take the sample lock before touching its tasks.
            $sample = LabSample::where('id', $sampleId)->whereNull('deleted_at')->lock(true)->find();
            if (!(new DataScopeService())->canAccessOwner((int) ($sample->created_by ?? 0))) {
                throw new BusinessException(4004, '测试任务不存在');
            }
            $task = TestTask::where('id', $id)->lock(true)->find();
            if (!$task) {
                throw new BusinessException(4004, '测试任务不存在');
            }
            if (!TestTaskState::canFinish((int) $task->status)) {
                throw new BusinessException(4009, '已完成的测试任务不能重复提交');
            }

            TestResult::where('task_id', $id)->whereNull('deleted_at')->update([
                'deleted_at' => date('Y-m-d H:i:s'),
                'updated_by' => $operatorId,
            ]);
            foreach ($results as $result) {
                TestResult::create($result + [
                    'task_id' => $id,
                    'created_by' => $operatorId,
                    'updated_by' => $operatorId,
                ]);
            }
            TestTask::where('id', $id)->update([
                'status' => TestTaskState::FINISHED,
                'conclusion' => $conclusion,
                'report_file_id' => $reportFileId,
                'tester_id' => (int) $task->tester_id ?: $operatorId,
                'updated_by' => $operatorId,
            ]);

            if ($sample) {
                // A locking read sees the latest committed result after waiting for another completion.
                $remaining = TestTask::where('sample_id', $sampleId)
                    ->whereIn('status', [TestTaskState::PENDING, TestTaskState::TESTING])
                    ->whereNull('deleted_at')
                    ->field('id')->lock(true)->find();
                if (!$remaining) {
                    $sample->save([
                        'status' => LabSampleState::statusAfterAllTasksDone((int) $sample->status),
                        'updated_by' => $operatorId,
                    ]);
                }
            }
        });

        return $this->detail($id);
    }

    private function detail(int $id): array
    {
        [$rows] = $this->list(['id' => $id], 1, 1);
        if ($rows === []) {
            throw new BusinessException(4004, '测试任务不存在');
        }

        return $rows[0];
    }

    private function attachMetadata(array &$rows): void
    {
        if ($rows === []) {
            return;
        }
        $taskIds = array_map(static fn (array $row): int => (int) $row['id'], $rows);
        $sampleIds = array_values(array_unique(array_map(
            static fn (array $row): int => (int) $row['sample_id'],
            $rows
        )));
        $testerIds = array_values(array_unique(array_filter(array_map(
            static fn (array $row): int => (int) ($row['tester_id'] ?? 0),
            $rows
        ))));

        $samples = LabSample::whereIn('id', $sampleIds)->whereNull('deleted_at')
            ->field('id,sample_no,sample_name,product_id,status')->select()->toArray();
        $sampleMap = array_column($samples, null, 'id');
        $productIds = array_values(array_unique(array_filter(array_map(
            static fn (array $row): int => (int) ($row['product_id'] ?? 0),
            $samples
        ))));
        $products = $productIds === [] ? [] : Db::name('product')->whereIn('id', $productIds)
            ->whereNull('deleted_at')->field('id,product_name')->select()->toArray();
        $productMap = array_column($products, null, 'id');
        $users = $testerIds === [] ? [] : Db::name('user')->whereIn('id', $testerIds)
            ->whereNull('deleted_at')->field('id,username,real_name')->select()->toArray();
        $userMap = array_column($users, null, 'id');
        $resultRows = TestResult::whereIn('task_id', $taskIds)->whereNull('deleted_at')
            ->order('id')->select()->toArray();
        $resultsByTask = [];
        foreach ($resultRows as $result) {
            $resultsByTask[(int) $result['task_id']][] = $result;
        }

        foreach ($rows as &$row) {
            $sample = $sampleMap[(int) $row['sample_id']] ?? [];
            $tester = $userMap[(int) ($row['tester_id'] ?? 0)] ?? [];
            $status = (int) $row['status'];
            $row['sample_no'] = $sample['sample_no'] ?? null;
            $row['sample_name'] = $sample['sample_name'] ?? null;
            $row['sample_status'] = $sample['status'] ?? null;
            $row['product_name'] = $productMap[(int) ($sample['product_id'] ?? 0)]['product_name'] ?? null;
            $row['tester_name'] = $tester['real_name'] ?? ($tester['username'] ?? null);
            $row['status_name'] = self::STATUS_NAMES[$status] ?? '未知';
            $row['results'] = $resultsByTask[(int) $row['id']] ?? [];
            $row['result_total'] = count($row['results']);
            $row['result_failed'] = count(array_filter(
                $row['results'],
                static fn (array $item): bool => (int) ($item['judge'] ?? 0) === 2
            ));
            $row['can_finish'] = TestTaskState::canFinish($status);
            $row['next_action'] = $row['can_finish'] ? 'FINISH_TEST' : 'CLOSED';
        }
    }

    private function normalizeResults(mixed $value): array
    {
        if (!is_array($value) || $value === []) {
            throw new BusinessException(422, '测试完成前至少需要一条测试结果');
        }
        $results = [];
        foreach ($value as $index => $item) {
            if (!is_array($item)) {
                throw new BusinessException(422, '第 ' . ($index + 1) . ' 条测试结果格式不正确');
            }
            $judge = (int) ($item['judge'] ?? 0);
            if (!in_array($judge, [1, 2], true)) {
                throw new BusinessException(422, '第 ' . ($index + 1) . ' 条测试结果判定只能为合格或不合格');
            }
            $results[] = [
                'item_name' => $this->requiredText($item['item_name'] ?? null, '测试项', 128),
                'method' => $this->nullableText($item['method'] ?? null, '测试方法', 255),
                'measured' => $this->nullableText($item['measured'] ?? null, '实测值', 64),
                'requirement' => $this->nullableText($item['requirement'] ?? null, '测试要求', 128),
                'judge' => $judge,
                'remark' => $this->nullableText($item['remark'] ?? null, '结果备注', 255),
            ];
        }

        return $results;
    }

    private function requiredText(mixed $value, string $label, int $maxLength): string
    {
        $text = trim((string) ($value ?? ''));
        if ($text === '' || mb_strlen($text) > $maxLength) {
            throw new BusinessException(422, $label . '不能为空且不能超过 ' . $maxLength . ' 字');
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
            throw new BusinessException(422, $label . '不能超过 ' . $maxLength . ' 字');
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
}
