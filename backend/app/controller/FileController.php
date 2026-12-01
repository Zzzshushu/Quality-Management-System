<?php

namespace app\controller;

use app\common\ApiResponse;
use app\common\PageRequest;
use app\service\FileService;
use think\Response;

class FileController extends BaseController
{
    public function upload(): Response
    {
        return ApiResponse::success((new FileService())->upload(
            $this->request->file('file'),
            $this->request->post(),
            $this->userId(),
            $this->app->getRootPath()
        ));
    }

    public function list(): Response
    {
        [$page, $size] = PageRequest::from($this->request);
        [$list, $total] = (new FileService())->list($this->request->get(), $page, $size);
        return ApiResponse::pagination($list, $total, $page, $size);
    }

    public function download(): Response
    {
        $result = (new FileService())->download((int) $this->request->get('id', 0), $this->app->getRootPath());
        return download($result['path'], $result['name'])->contentType($result['mime'])
            ->header(['Cache-Control' => 'private, no-store']);
    }
}
