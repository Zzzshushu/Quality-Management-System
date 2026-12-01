<?php

namespace app\service;

use app\exception\BusinessException;
use app\model\LabSample;
use app\model\Product;
use DateTimeImmutable;
use think\facade\Db;

class LabSampleService
{
    private const STATUS_NAMES = [
        LabSampleState::PENDING => '待检',
        LabSampleState::TESTING => '测试中',
        LabSampleState::COMPLETED => '已完成',
        LabSampleState::ADMITTED => '已承认',
    ];

    private const TYPE_NAMES = [
        LabSampleState::TYPE_ADMISSION => '承认',
        LabSampleState::TYPE_TESTING => '测试',
    ];

    private const SOURCE_NAMES = [
        'INCOMING' => '来料',
        'PROCESS' => '制程',
        'COMPLAINT' => '客诉',
        'NPI' => 'NPI',
        'SUBMISSION' => '送检',
        '来料' => '来料',
        '制程' => '制程',
        '客诉' => '客诉',
        '送检' => '送检',
    ];

    public function list(array $filters, int $page, int $pageSize): array
    {
        $query = Db::name('lab_sample')->alias('s')
            ->leftJoin('user u', 'u.id = s.created_by AND u.deleted_at IS NULL')
            ->whereNull('s.deleted_at')->field('s.*');
        (new DataScopeService())->apply($query, 'u.dept_id', 's.created_by');
        foreach (['id', 'source_id', 'product_id', 'sample_type', 'status'] as $field) {
            if (isset($filters[$field]) && $filters[$field] !== '') {
                $query->where('s.' . $field, (int) $filters[$field]);
            }
        }
        $sourceType = strtoupper(trim((string) ($filters['source_type'] ?? '')));
        if ($sourceType !== '') {
            $query->where('s.source_type', $sourceType);
        }
        $keyword = trim((string) ($filters['keyword'] ?? ''));
        if ($keyword !== '') {
            $query->where(function ($q) use ($keyword): void {
                $q->whereLike('s.sample_no', '%' . $keyword . '%')
                    ->whereOr('s.sample_name', 'like', '%' . $keyword . '%')
                    ->whereOr('s.remark', 'like', '%' . $keyword . '%');
            });
        }
        foreach (['date_from' => '>=', 'date_to' => '<='] as $field => $operator) {
            $value = trim((string) ($filters[$field] ?? ''));
            if ($value !== '') {
                $query->where('s.received_date', $operator, $this->requiredDate($value, '接收日期'));
            }
        }

        $total = (clone $query)->count();
        $rows = $query->order('s.id', 'desc')->page($page, $pageSize)->select()->toArray();
        $this->attachMetadata($rows);

        return [$rows, $total];
    }

    public function create(array $data, int $operatorId): array
    {
        $number = $this->nullableText($data['sample_no'] ?? null, '样品编号', 64);
        $name = $this->nullableText($data['sample_name'] ?? null, '样品名称', 128);
        $type = (int) ($data['sample_type'] ?? 0);
        $qty = trim((string) ($data['qty'] ?? ''));
        if (
            $name === null || !in_array($type, [LabSampleState::TYPE_ADMISSION, LabSampleState::TYPE_TESTING], true)
            || !preg_match('/^\d{1,14}(?:\.\d{1,4})?$/D', $qty) || (float) $qty <= 0
        ) {
            throw new BusinessException(422, '请填写样品名称、有效的样品类型及大于零的数量');
        }
        if ($number !== null && Db::name('lab_sample')->where('sample_no', $number)->find()) {
            throw new BusinessException(422, '样品编号已存在');
        }
        $productId = (int) ($data['product_id'] ?? 0) ?: null;
        if ($productId !== null && !Product::where('id', $productId)->where('status', 1)->whereNull('deleted_at')->find()) {
            throw new BusinessException(422, '请选择有效的产品');
        }
        $sample = LabSample::create([
            'sample_no' => $number ?? (new CodeRuleService())->next('SAMPLE'),
            'sample_name' => $name,
            'sample_type' => $type,
            'source_type' => 'SUBMISSION',
            'product_id' => $productId,
            'qty' => $qty,
            'received_date' => $this->requiredDate(trim((string) ($data['received_date'] ?? '')), '接收日期'),
            'status' => LabSampleState::PENDING,
            'remark' => $this->nullableText($data['remark'] ?? null, '备注', 255),
            'created_by' => $operatorId,
            'updated_by' => $operatorId,
        ]);

        return $this->detail((int) $sample->id);
    }

    public function admit(array $data, int $operatorId): array
    {
        $id = (int) ($data['id'] ?? 0);
        if ($id <= 0) {
            throw new BusinessException(422, '样品 ID 不能为空');
        }
        $remark = $this->nullableText($data['remark'] ?? null, '承认备注', 255);

        Db::transaction(function () use ($id, $remark, $operatorId): void {
            $sample = LabSample::where('id', $id)->lock(true)->find();
            if (!$sample || !(new DataScopeService())->canAccessOwner((int) $sample->created_by)) {
                throw new BusinessException(4004, '样品不存在');
            }
            if (!LabSampleState::canAdmit((int) $sample->status, (int) $sample->sample_type)) {
                throw new BusinessException(4009, '只有测试已完成且类型为承认的样品可以执行承认');
            }
            $values = [
                'status' => LabSampleState::ADMITTED,
                'updated_by' => $operatorId,
            ];
            if ($remark !== null) {
                $values['remark'] = $remark;
            }
            LabSample::where('id', $id)->update($values);
        });

        return $this->detail($id);
    }

    private function detail(int $id): array
    {
        [$rows] = $this->list(['id' => $id], 1, 1);
        if ($rows === []) {
            throw new BusinessException(4004, '样品不存在');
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
        $products = $productIds === [] ? [] : Product::whereIn('id', $productIds)
            ->whereNull('deleted_at')->field('id,product_code,product_name')->select()->toArray();
        $productMap = array_column($products, null, 'id');

        foreach ($rows as &$row) {
            $product = $productMap[(int) ($row['product_id'] ?? 0)] ?? [];
            $status = (int) $row['status'];
            $type = (int) $row['sample_type'];
            $source = (string) ($row['source_type'] ?? '');
            $row['product_code'] = $product['product_code'] ?? null;
            $row['product_name'] = $product['product_name'] ?? null;
            $row['status_name'] = self::STATUS_NAMES[$status] ?? '未知';
            $row['sample_type_name'] = self::TYPE_NAMES[$type] ?? '未知';
            $row['source_name'] = self::SOURCE_NAMES[$source] ?? ($source !== '' ? $source : '未标记');
            $row['can_admit'] = LabSampleState::canAdmit($status, $type);
            $row['next_action'] = $row['can_admit'] ? 'ADMIT' : match ($status) {
                LabSampleState::PENDING => 'START_TEST',
                LabSampleState::TESTING => 'FINISH_TEST',
                LabSampleState::ADMITTED => 'CLOSED',
                default => 'NONE',
            };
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

    private function requiredDate(string $value, string $label): string
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if (!$date || $date->format('Y-m-d') !== $value) {
            throw new BusinessException(422, $label . '格式必须为 YYYY-MM-DD');
        }

        return $value;
    }
}
