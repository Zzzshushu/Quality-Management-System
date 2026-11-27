<?php

namespace app\controller;

use app\common\ApiResponse;
use app\exception\BusinessException;
use app\common\PageRequest;
use app\service\FileService;
use think\facade\Db;
use think\Response;

class FileController extends BaseController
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

    public function upload(): Response
    {
        $file = $this->request->file('file');
        if (!$file) {
            throw new BusinessException(422, '请选择上传文件');
        }

        $originalName = (string) $file->getOriginalName();
        $extension = strtolower((string) $file->getOriginalExtension());
        $mimeType = (string) $file->getMime();
        $fileSize = (int) $file->getSize();
        $maxSize = (int) env('UPLOAD_MAX_SIZE', 20971520);
        if (!in_array($extension, self::ALLOWED_EXTENSIONS, true)) {
            throw new BusinessException(422, '文件类型不允许');
        }
        if (!in_array($mimeType, self::ALLOWED_MIME_TYPES, true)) {
            throw new BusinessException(422, '文件 MIME 类型不允许');
        }
        if ($fileSize > $maxSize) {
            throw new BusinessException(422, '文件大小超过限制');
        }

        $month = date('Ym');
        $storedName = bin2hex(random_bytes(16)) . '.' . $extension;
        $directory = $this->app->getRootPath()
            . 'public' . DIRECTORY_SEPARATOR
            . 'storage' . DIRECTORY_SEPARATOR
            . 'files' . DIRECTORY_SEPARATOR
            . $month;

        if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new BusinessException(500, '上传目录创建失败');
        }

        $file->move($directory, $storedName);
        $relativePath = '/storage/files/' . $month . '/' . $storedName;
        $bizType = trim((string) $this->request->post('biz_type', 'general'));
        $bizId = $this->request->post('biz_id');

        $id = Db::name('file')->insertGetId([
            'biz_type' => $bizType,
            'biz_id' => $bizId === '' || $bizId === null ? null : (int) $bizId,
            'file_name' => $originalName,
            'file_path' => $relativePath,
            'file_size' => $fileSize,
            'file_ext' => $extension,
            'mime_type' => $mimeType,
            'uploader_id' => $this->userId(),
            'created_by' => $this->userId(),
        ]);

        return ApiResponse::success([
            'id' => (int) $id,
            'file_name' => $originalName,
            'file_path' => $relativePath,
            'file_size' => $fileSize,
            'mime_type' => $mimeType,
        ]);
    }

    public function list(): Response
    {
        [$page, $size] = PageRequest::from($this->request);
        [$list, $total] = (new FileService())->list($this->request->get(), $page, $size);
        return ApiResponse::pagination($list, $total, $page, $size);
    }
}
