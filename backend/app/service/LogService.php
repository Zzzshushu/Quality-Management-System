<?php

namespace app\service;

use think\facade\Db;

class LogService
{
    public function list(array $filters, int $page, int $pageSize): array
    {
        $query = Db::name('operation_log')->alias('l')
            ->leftJoin('user u', 'u.id = l.user_id AND u.deleted_at IS NULL')
            ->field('l.*,u.username,u.real_name')
            ->order('l.id', 'desc');

        foreach (['user_id', 'result_code'] as $field) {
            if (isset($filters[$field]) && $filters[$field] !== '') {
                $query->where('l.' . $field, (int) $filters[$field]);
            }
        }
        foreach (['module', 'action', 'method'] as $field) {
            $value = trim((string) ($filters[$field] ?? ''));
            if ($value !== '') {
                $query->where('l.' . $field, $value);
            }
        }
        if (!empty($filters['date_from'])) {
            $query->whereTime('l.created_at', '>=', $filters['date_from'] . ' 00:00:00');
        }
        if (!empty($filters['date_to'])) {
            $query->whereTime('l.created_at', '<=', $filters['date_to'] . ' 23:59:59');
        }

        $total = (clone $query)->count();
        $list = $query->page($page, $pageSize)->select()->toArray();
        return [$list, $total];
    }
}
