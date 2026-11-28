<?php

namespace app\controller;

use app\common\ApiResponse;
use app\common\PageRequest;
use app\service\AuditService;
use think\Response;

class AuditController extends BaseController
{
    public function list(): Response
    {
        [$page, $size] = PageRequest::from($this->request);
        [$list, $total] = (new AuditService())->list($this->request->get(), $page, $size);

        return ApiResponse::pagination($list, $total, $page, $size);
    }

    public function save(): Response
    {
        return ApiResponse::success(
            (new AuditService())->save($this->request->post(), $this->userId())
        );
    }
}
