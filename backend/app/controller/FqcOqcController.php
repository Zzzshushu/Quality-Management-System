<?php

namespace app\controller;

use app\common\ApiResponse;
use app\common\PageRequest;
use app\service\FqcOqcService;
use think\Response;

class FqcOqcController extends BaseController
{
    public function fqcList(): Response
    {
        [$page, $size] = PageRequest::from($this->request);
        [$list, $total] = (new FqcOqcService())
            ->orders($this->request->get(), $page, $size, 'FQC');

        return ApiResponse::pagination($list, $total, $page, $size);
    }

    public function fqcJudge(): Response
    {
        return ApiResponse::success(
            (new FqcOqcService())->judgeFqc($this->request->post(), $this->userId())
        );
    }

    public function oqcList(): Response
    {
        [$page, $size] = PageRequest::from($this->request);
        [$list, $total] = (new FqcOqcService())
            ->orders($this->request->get(), $page, $size, 'OQC');

        return ApiResponse::pagination($list, $total, $page, $size);
    }

    public function oqcJudge(): Response
    {
        return ApiResponse::success(
            (new FqcOqcService())->judgeOqc($this->request->post(), $this->userId())
        );
    }
}
