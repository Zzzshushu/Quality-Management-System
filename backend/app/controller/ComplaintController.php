<?php

namespace app\controller;

use app\common\ApiResponse;
use app\common\PageRequest;
use app\service\ComplaintService;
use think\Response;

class ComplaintController extends BaseController
{
    public function list(): Response
    {
        [$page, $size] = PageRequest::from($this->request);
        [$list, $total] = (new ComplaintService())->list($this->request->get(), $page, $size);

        return ApiResponse::pagination($list, $total, $page, $size);
    }

    public function save(): Response
    {
        return ApiResponse::success(
            (new ComplaintService())->save($this->request->post(), $this->userId())
        );
    }

    public function reply(): Response
    {
        return ApiResponse::success(
            (new ComplaintService())->reply($this->request->post(), $this->userId())
        );
    }
}
