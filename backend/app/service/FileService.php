<?php

namespace app\service;

use think\facade\Db;

class FileService
{
    public function list(array $filters, int $page, int $pageSize): array
    {
        $query = Db::name('file')->alias('f')
            ->leftJoin('user u', 'u.id = f.uploader_id AND u.deleted_at IS NULL')
            ->whereNull('f.deleted_at')
            ->field('f.*,u.username,u.real_name');

        $bizType = trim((string) ($filters['biz_type'] ?? ''));
        if ($bizType !== '') {
            $query->where('f.biz_type', $bizType);
        }
        if (isset($filters['biz_id']) && $filters['biz_id'] !== '') {
            $query->where('f.biz_id', (int) $filters['biz_id']);
        }
        $keyword = trim((string) ($filters['keyword'] ?? ''));
        if ($keyword !== '') {
            $query->whereLike('f.file_name', '%' . $keyword . '%');
        }

        $total = (clone $query)->count();
        $list = $query->order('f.id', 'desc')->page($page, $pageSize)->select()->toArray();
        return [$list, $total];
    }
}