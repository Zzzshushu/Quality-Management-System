<?php

namespace app\controller;

use app\common\ApiResponse;
use app\common\PageRequest;
use app\exception\BusinessException;
use app\service\IpqcService;
use think\Response;

class IpqcController extends BaseController
{
    public function orderList(): Response
    {
        [$page, $size] = PageRequest::from($this->request);
        [$list, $total] = (new IpqcService())->orders($this->request->get(), $page, $size);

        return ApiResponse::pagination($list, $total, $page, $size);
    }

    public function orderDetail(): Response
    {
        $id = (int) $this->request->get('id', 0);
        if ($id <= 0) {
            throw new BusinessException(422, 'id 不能为空');
        }

        return ApiResponse::success((new IpqcService())->orderDetail($id));
    }

    public function firstArticleSave(): Response
    {
        return ApiResponse::success(
            (new IpqcService())->saveInspection($this->request->post(), 'FAI', $this->userId())
        );
    }

    public function patrolSave(): Response
    {
        return ApiResponse::success(
            (new IpqcService())->saveInspection($this->request->post(), 'PATROL', $this->userId())
        );
    }

    public function lineStopList(): Response
    {
        [$page, $size] = PageRequest::from($this->request);
        [$list, $total] = (new IpqcService())->lineStops($this->request->get(), $page, $size);

        return ApiResponse::pagination($list, $total, $page, $size);
    }

    public function lineStopSave(): Response
    {
        return ApiResponse::success(
            (new IpqcService())->saveLineStop($this->request->post(), $this->userId())
        );
    }

    public function lineStopApprove(): Response
    {
        return ApiResponse::success(
            (new IpqcService())->approveLineStop($this->request->post(), $this->userId())
        );
    }

    public function lineStopResume(): Response
    {
        return ApiResponse::success(
            (new IpqcService())->resumeLineStop($this->request->post(), $this->userId())
        );
    }
}
