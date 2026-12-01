<?php

namespace app\service;

use app\common\AuthContext;
use app\exception\BusinessException;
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
        $userId = (int) (AuthContext::user()['id'] ?? 0);
        $query = Db::name('file')->alias('f')
            ->leftJoin('user u', 'u.id = COALESCE(NULLIF(f.uploader_id, 0), f.created_by) AND u.deleted_at IS NULL')
            ->whereNull('f.deleted_at')
            ->where(function ($query) use ($userId): void {
                $query->where('f.biz_type', '<>', ReportExportState::FILE_BIZ_TYPE)
                    ->whereOr('f.uploader_id', $userId);
            })
            ->field('f.*,u.username,u.real_name');
        (new DataScopeService())->apply($query, 'u.dept_id', 'u.id');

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
        $userId = (int) (AuthContext::user()['id'] ?? 0);
        if ($file['biz_type'] === ReportExportState::FILE_BIZ_TYPE) {
            $task = (new ReportExportService())->getStatus($id, $userId);
            if (!$task['ready']) {
                throw new BusinessException(4009, '导出文件尚未就绪');
            }
        } else {
            $this->assertAccess($file);
        }
        $relative = ltrim(str_replace('/', DIRECTORY_SEPARATOR, (string) $file['file_path']), DIRECTORY_SEPARATOR);
        $path = rtrim($rootPath, '\\/') . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . $relative;
        $realPath = realpath($path);
        $publicRoot = realpath(rtrim($rootPath, '\\/') . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'storage');
        if (
            $realPath === false || $publicRoot === false
            || !str_starts_with($realPath, $publicRoot . DIRECTORY_SEPARATOR)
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

    public function assertAttachable(int $id, string $label): void
    {
        $file = Db::name('file')->where('id', $id)->whereNull('deleted_at')->find();
        if (!$file || $file['biz_type'] === ReportExportState::FILE_BIZ_TYPE) {
            throw new BusinessException(422, $label . '不存在或不能用作业务附件');
        }
        $userId = (int) (AuthContext::user()['id'] ?? 0);
        if (!$this->canManage($file, $userId, (new PermissionService())->codesForUser($userId))) {
            throw new BusinessException(4004, $label . '不存在');
        }
    }

    private function canManage(array $file, int $userId, array $permissions): bool
    {
        $ownerId = (int) ($file['uploader_id'] ?? 0) ?: (int) ($file['created_by'] ?? 0);
        return ($ownerId === $userId && $userId > 0)
            || (in_array('system:file:list', $permissions, true) && (new DataScopeService())->canAccessOwner($ownerId));
    }

    private function assertAccess(array $file): void
    {
        $userId = (int) (AuthContext::user()['id'] ?? 0);
        $permissions = (new PermissionService())->codesForUser($userId);
        if ($this->canManage($file, $userId, $permissions)) {
            return;
        }

        $id = (int) $file['id'];
        if (in_array('doc:list', $permissions, true)
            && Db::name('document')->where('file_id', $id)->whereNull('deleted_at')->find()
        ) {
            return;
        }
        if (in_array('audit:list', $permissions, true)
            && Db::name('audit_record')->where('report_file_id', $id)->whereNull('deleted_at')->find()
        ) {
            return;
        }
        if (in_array('lab:task:list', $permissions, true)) {
            $tasks = Db::name('test_task')->alias('t')
                ->join('lab_sample s', 's.id = t.sample_id AND s.deleted_at IS NULL')
                ->leftJoin('user u', 'u.id = s.created_by AND u.deleted_at IS NULL')
                ->where('t.report_file_id', $id)->whereNull('t.deleted_at')->field('t.id');
            if ((new DataScopeService())->apply($tasks, 'u.dept_id', 's.created_by')->find()) {
                return;
            }
        }
        throw new BusinessException(4004, '附件不存在');
    }
}
