<?php

namespace app\controller;

use app\common\ApiResponse;
use app\common\PageRequest;
use app\service\DocumentService;
use think\Response;

class DocumentController extends BaseController
{
    public function list(): Response
    {
        [$page, $size] = PageRequest::from($this->request);
        [$list, $total] = (new DocumentService())->list($this->request->get(), $page, $size);

        return ApiResponse::pagination($list, $total, $page, $size);
    }

    public function save(): Response
    {
        return ApiResponse::success(
            (new DocumentService())->save($this->request->post(), $this->userId())
        );
    }
}
