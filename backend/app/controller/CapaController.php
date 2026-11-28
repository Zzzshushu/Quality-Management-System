<?php

namespace app\controller;

use app\common\ApiResponse;
use app\common\PageRequest;
use app\service\CapaService;
use think\Response;

class CapaController extends BaseController
{
    public function list(): Response
    {
        [$page, $size] = PageRequest::from($this->request);
        [$list, $total] = (new CapaService())->list($this->request->get(), $page, $size);

        return ApiResponse::pagination($list, $total, $page, $size);
    }

    public function save(): Response
    {
        return ApiResponse::success(
            (new CapaService())->save($this->request->post(), $this->userId())
        );
    }

    public function verify(): Response
    {
        return ApiResponse::success(
            (new CapaService())->verify($this->request->post(), $this->userId())
        );
    }
}
