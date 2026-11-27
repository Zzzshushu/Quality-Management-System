<?php

namespace app\controller;

use app\common\ApiResponse;
use app\common\PageRequest;
use app\service\IqcService;
use think\Response;

class IqcController extends BaseController
{
    public function lotList(): Response
    {
        [$page, $size] = PageRequest::from($this->request);
        [$list, $total] = (new IqcService())->lots($this->request->get(), $page, $size);

        return ApiResponse::pagination($list, $total, $page, $size);
    }

    public function lotSave(): Response
    {
        return ApiResponse::success(
            (new IqcService())->saveLot($this->request->post(), $this->userId())
        );
    }

    public function orderList(): Response
    {
        [$page, $size] = PageRequest::from($this->request);
        [$list, $total] = (new IqcService())->orders($this->request->get(), $page, $size);

        return ApiResponse::pagination($list, $total, $page, $size);
    }

    public function orderSave(): Response
    {
        return ApiResponse::success(
            (new IqcService())->saveOrder($this->request->post(), $this->userId())
        );
    }

    public function judge(): Response
    {
        return ApiResponse::success(
            (new IqcService())->judge($this->request->post(), $this->userId())
        );
    }

    public function ncrCreate(): Response
    {
        return ApiResponse::success(
            (new IqcService())->createNcr($this->request->post(), $this->userId())
        );
    }
}
