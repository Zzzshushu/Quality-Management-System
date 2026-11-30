<?php

namespace app\service;

use think\facade\Db;

class FileService
{
    private const ALLOWED_EXTENSIONS = [
        'pdf', 'xls', 'xlsx', 'csv', 'doc', 'docx',
        'png', 'jpg', 'jpeg', 'gif',
    ];

    private const ALLOWED_MIME_TYPES = [
        'application/pdf',
        'application/vnd.ms-excel',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'text/csv',
        'application/msword',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'image/png',
        'image/jpeg',
        'image/gif',
    ];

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

    public function upload(mixed $file, array $post, int $userId, string $rootPath): array
    {
        if (!$file) {
            throw new \app\exception\BusinessException(422, '请选择上传文件');
        }

        $originalName = (string) $file->getOriginalName();
        $extension = strtolower((string) $file->getOriginalExtension());
        $mimeType = (string) $file->getMime();
        $fileSize = (int) $file->getSize();
        $maxSize = (int) env('UPLOAD_MAX_SIZE', 20971520);
        if (
            !in_array($extension, self::ALLOWED_EXTENSIONS, true)
            || !in_array($mimeType, self::ALLOWED_MIME_TYPES, true)
        ) {
            throw new \app\exception\BusinessException(422, '文件类型或 MIME 类型不允许');
        }
        if ($fileSize > $maxSize) {
            throw new \app\exception\BusinessException(422, '文件大小超过限制');
        }

        $month = date('Ym');
        $storedName = bin2hex(random_bytes(16)) . '.' . $extension;
        $directory = rtrim($rootPath, '\\/') . DIRECTORY_SEPARATOR . 'public'
            . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'files'
            . DIRECTORY_SEPARATOR . $month;
        if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new \app\exception\BusinessException(500, '上传目录创建失败');
        }
        $file->move($directory, $storedName);
        $relativePath = '/storage/files/' . $month . '/' . $storedName;
        $bizType = trim((string) ($post['biz_type'] ?? 'general'));
        $bizId = $post['biz_id'] ?? null;

        $id = (int) Db::name('file')->insertGetId([
            'biz_type' => $bizType,
            'biz_id' => $bizId === '' || $bizId === null ? null : (int) $bizId,
            'file_name' => $originalName,
            'file_path' => $relativePath,
            'file_size' => $fileSize,
            'file_ext' => $extension,
            'mime_type' => $mimeType,
            'uploader_id' => $userId,
            'created_by' => $userId,
        ]);

        return [
            'id' => $id,
            'file_name' => $originalName,
            'file_path' => $relativePath,
            'file_size' => $fileSize,
            'mime_type' => $mimeType,
        ];
    }

    public function download(int $id, string $rootPath): array
    {
        if ($id <= 0) {
            throw new \app\exception\BusinessException(422, '文件 ID 不能为空');
        }
        $file = Db::name('file')->where('id', $id)->whereNull('deleted_at')->find();
        if (!$file) {
            throw new \app\exception\BusinessException(4004, '附件不存在');
        }
        $relative = ltrim(str_replace('/', DIRECTORY_SEPARATOR, (string) $file['file_path']), DIRECTORY_SEPARATOR);
        $path = rtrim($rootPath, '\\/') . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . $relative;
        $realPath = realpath($path);
        $publicRoot = realpath(rtrim($rootPath, '\\/') . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'storage');
        if (
            $realPath === false || $publicRoot === false || !str_starts_with($realPath, $publicRoot)
            || !is_file($realPath)
        ) {
            throw new \app\exception\BusinessException(4004, '附件文件不存在');
        }

        return [
            'path' => $realPath,
            'name' => (string) $file['file_name'],
            'mime' => (string) $file['mime_type'],
        ];
    }
}
