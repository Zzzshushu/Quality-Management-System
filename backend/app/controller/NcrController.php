<?php

namespace app\controller;

use app\common\ApiResponse;
use app\common\PageRequest;
use app\service\NcrService;
use think\Response;

class NcrController extends BaseController
{
    public function list(): Response
    {
        [$page, $size] = PageRequest::from($this->request);
        [$list, $total] = (new NcrService())->list($this->request->get(), $page, $size);

        return ApiResponse::pagination($list, $total, $page, $size);
    }

    public function mrb(): Response
    {
        return ApiResponse::success(
            (new NcrService())->submitMrb($this->request->post(), $this->userId())
        );
    }

    public function dispose(): Response
    {
        return ApiResponse::success(
            (new NcrService())->dispose($this->request->post(), $this->userId())
        );
    }
}
