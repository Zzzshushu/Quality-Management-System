<?php

namespace app\controller;

use app\common\ApiResponse;
use app\common\PageRequest;
use app\service\EightDService;
use think\Response;

class EightDController extends BaseController
{
    public function list(): Response
    {
        [$page, $size] = PageRequest::from($this->request);
        [$list, $total] = (new EightDService())->list($this->request->get(), $page, $size);

        return ApiResponse::pagination($list, $total, $page, $size);
    }

    public function save(): Response
    {
        return ApiResponse::success(
            (new EightDService())->save($this->request->post(), $this->userId())
        );
    }

    public function submit(): Response
    {
        return ApiResponse::success(
            (new EightDService())->submit($this->request->post(), $this->userId())
        );
    }
}
