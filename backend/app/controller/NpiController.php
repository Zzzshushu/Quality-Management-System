<?php

namespace app\controller;

use app\common\ApiResponse;
use app\common\PageRequest;
use app\service\NpiService;
use think\Response;

class NpiController extends BaseController
{
    public function list(): Response
    {
        [$page, $size] = PageRequest::from($this->request);
        [$list, $total] = (new NpiService())->list($this->request->get(), $page, $size);

        return ApiResponse::pagination($list, $total, $page, $size);
    }

    public function save(): Response
    {
        return ApiResponse::success(
            (new NpiService())->save($this->request->post(), $this->userId())
        );
    }
}
