<?php

namespace app\controller;

use app\common\ApiResponse;
use app\common\PageRequest;
use app\service\EquipmentService;
use think\Response;

class EquipmentController extends BaseController
{
    public function list(): Response
    {
        [$page, $size] = PageRequest::from($this->request);
        [$list, $total] = (new EquipmentService())->list($this->request->get(), $page, $size);

        return ApiResponse::pagination($list, $total, $page, $size);
    }

    public function calibrate(): Response
    {
        return ApiResponse::success(
            (new EquipmentService())->calibrate($this->request->post(), $this->userId())
        );
    }
}
