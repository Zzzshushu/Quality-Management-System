<?php

namespace app\service;

use app\exception\BusinessException;
use app\model\Equipment;
use DateTimeImmutable;
use think\facade\Db;

class EquipmentService
{
    private const STATUS_NAMES = [
        EquipmentState::NORMAL => '正常',
        EquipmentState::DUE => '待校准',
        EquipmentState::DISABLED => '停用',
    ];

    public function list(array $filters, int $page, int $pageSize): array
    {
        $query = Db::name('equipment')->alias('e')
            ->leftJoin('user u', 'u.id = COALESCE(NULLIF(e.owner_id, 0), e.created_by) AND u.deleted_at IS NULL')
            ->whereNull('e.deleted_at')->field('e.*');
        (new DataScopeService())->apply($query, 'u.dept_id', 'u.id');
        foreach (['id', 'status', 'owner_id'] as $field) {
            if (isset($filters[$field]) && $filters[$field] !== '') {
                $query->where('e.' . $field, (int) $filters[$field]);
            }
        }
        $keyword = trim((string) ($filters['keyword'] ?? ''));
        if ($keyword !== '') {
            $query->where(function ($q) use ($keyword): void {
                $q->whereLike('e.equip_code', '%' . $keyword . '%')
                    ->whereOr('e.equip_name', 'like', '%' . $keyword . '%')
                    ->whereOr('e.model', 'like', '%' . $keyword . '%')
                    ->whereOr('e.location', 'like', '%' . $keyword . '%');
            });
        }
        foreach (['date_from' => '>=', 'date_to' => '<='] as $field => $operator) {
            $value = trim((string) ($filters[$field] ?? ''));
            if ($value !== '') {
                $query->where('e.next_calibrate_date', $operator, $this->requiredDate($value, '校准日期'));
            }
        }

        $total = (clone $query)->count();
        $rows = $query->order('e.next_calibrate_date')->order('e.id', 'desc')->page($page, $pageSize)->select()->toArray();
        $this->attachMetadata($rows);

        return [$rows, $total];
    }

    public function calibrate(array $data, int $operatorId): array
    {
        $id = (int) ($data['id'] ?? 0);
        if ($id <= 0) {
            throw new BusinessException(422, '设备/量具 ID 不能为空');
        }
        $calibrateDate = $this->nullableDate($data['calibrate_date'] ?? null, '校准日期') ?: date('Y-m-d');
        $cycle = (int) ($data['calibrate_cycle'] ?? 0);

        Db::transaction(function () use ($id, $calibrateDate, $cycle, $operatorId): void {
            $equipment = Equipment::where('id', $id)->lock(true)->find();
            if (!$equipment || !(new DataScopeService())->canAccessOwner(
                (int) $equipment->owner_id ?: (int) $equipment->created_by
            )) {
                throw new BusinessException(4004, '设备/量具不存在');
            }
            if (!EquipmentState::canCalibrate((int) $equipment->status)) {
                throw new BusinessException(4009, '停用的设备/量具不能登记校准');
            }
            $effectiveCycle = $cycle > 0 ? $cycle : (int) $equipment->calibrate_cycle;
            if ($effectiveCycle <= 0 || $effectiveCycle > 3650) {
                throw new BusinessException(422, '校准周期必须为 1-3650 天');
            }
            Equipment::where('id', $id)->update([
                'calibrate_cycle' => $effectiveCycle,
                'last_calibrate_date' => $calibrateDate,
                'next_calibrate_date' => EquipmentState::nextCalibrateDate($calibrateDate, $effectiveCycle),
                'status' => EquipmentState::NORMAL,
                'updated_by' => $operatorId,
            ]);
        });

        return $this->detail($id);
    }

    private function detail(int $id): array
    {
        [$rows] = $this->list(['id' => $id], 1, 1);
        if ($rows === []) {
            throw new BusinessException(4004, '设备/量具不存在');
        }

        return $rows[0];
    }

    private function attachMetadata(array &$rows): void
    {
        if ($rows === []) {
            return;
        }
        $ownerIds = array_values(array_unique(array_filter(array_map(
            static fn (array $row): int => (int) ($row['owner_id'] ?? 0),
            $rows
        ))));
        $owners = $ownerIds === [] ? [] : Db::name('user')->whereIn('id', $ownerIds)
            ->whereNull('deleted_at')->field('id,username,real_name')->select()->toArray();
        $ownerMap = array_column($owners, null, 'id');

        foreach ($rows as &$row) {
            $owner = $ownerMap[(int) ($row['owner_id'] ?? 0)] ?? [];
            $status = (int) $row['status'];
            $nextDate = $row['next_calibrate_date'] ?? null;
            $row['owner_name'] = $owner['real_name'] ?? ($owner['username'] ?? null);
            $row['status_name'] = self::STATUS_NAMES[$status] ?? '未知';
            $row['due_status'] = EquipmentState::dueStatus($nextDate, $status);
            $row['days_remaining'] = $nextDate
                ? (int) (new DateTimeImmutable('today'))->diff(new DateTimeImmutable($nextDate))->format('%r%a')
                : null;
            $row['can_calibrate'] = EquipmentState::canCalibrate($status);
            $row['next_action'] = $row['can_calibrate'] ? 'CALIBRATE' : 'NONE';
        }
    }

    private function nullableDate(mixed $value, string $label): ?string
    {
        $text = trim((string) ($value ?? ''));
        if ($text === '') {
            return null;
        }

        return $this->requiredDate($text, $label);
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
