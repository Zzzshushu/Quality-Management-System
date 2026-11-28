<?php

namespace app\controller;

use app\common\ApiResponse;
use app\common\PageRequest;
use app\service\SupplierAssessService;
use app\service\SupplierImproveService;
use think\Response;

class SupplierQualityController extends BaseController
{
    public function assessList(): Response
    {
        [$page, $size] = PageRequest::from($this->request);
        [$list, $total] = (new SupplierAssessService())->list($this->request->get(), $page, $size);

        return ApiResponse::pagination($list, $total, $page, $size);
    }

    public function assessSave(): Response
    {
        return ApiResponse::success(
            (new SupplierAssessService())->save($this->request->post(), $this->userId())
        );
    }

    public function improveList(): Response
    {
        [$page, $size] = PageRequest::from($this->request);
        [$list, $total] = (new SupplierImproveService())->list($this->request->get(), $page, $size);

        return ApiResponse::pagination($list, $total, $page, $size);
    }

    public function improveVerify(): Response
    {
        return ApiResponse::success(
            (new SupplierImproveService())->save($this->request->post(), $this->userId())
        );
    }
}
